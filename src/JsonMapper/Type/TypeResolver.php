<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\JsonMapper\Type;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException as CacheInvalidArgumentException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractorInterface;
use Symfony\Component\PropertyInfo\PropertyWriteInfo;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\UnionType;
use Symfony\Component\TypeInfo\TypeIdentifier;

use function array_map;
use function count;
use function hash;
use function in_array;
use function strtolower;

/**
 * Resolves property types using Symfony's PropertyInfo component.
 */
final readonly class TypeResolver
{
    /**
     * Schema token of the cached type shape. Bump it whenever the resolution semantics change,
     * so a persistent pool warmed by an earlier release stops serving entries that were resolved
     * under the old rules instead of silently withholding the new behaviour.
     */
    private const string CACHE_SCHEMA_VERSION = 'v5';

    /**
     * Leading segment of every cache key, ending in a separating dot. The full key appends a hash
     * of the class and property being resolved.
     *
     * Kept short on purpose: PSR-6 only guarantees that a pool accepts keys of up to 64
     * characters, and the hash below occupies 32 of them.
     */
    private const string CACHE_KEY_PREFIX = 'jsonmapper.pt.' . self::CACHE_SCHEMA_VERSION . '.';

    /**
     * Separator placed between the class and the property inside the hashed material. A NUL byte
     * cannot occur in either, so no pair of inputs can be rearranged into the same string.
     */
    private const string CACHE_KEY_SEPARATOR = "\0";

    /**
     * The type assumed when a property declares none.
     *
     * mixed rather than string: a property without type information makes no claim about its
     * value, so the mapper must not invent one. Defaulting to string meant only strings survived -
     * an int, an array or an object was reported as a mismatch and discarded, and before the
     * builtin strategy learned to refuse composites an array was written out as the literal
     * 'Array'. mixed has no settype() equivalent, so the value passes through as it arrived.
     *
     * @var BuiltinType<TypeIdentifier::MIXED>
     */
    private BuiltinType $defaultType;

    public function __construct(
        private PropertyInfoExtractorInterface $extractor,
        private ?CacheItemPoolInterface $cache = null,
    ) {
        $this->defaultType = new BuiltinType(TypeIdentifier::MIXED);
    }

    /**
     * Resolves the declared type for the provided property.
     *
     * @param class-string $className
     * @param string       $propertyName
     *
     * @return Type
     */
    public function resolve(string $className, string $propertyName): Type
    {
        $cached = $this->getCachedType($className, $propertyName);

        if ($cached instanceof Type) {
            return $cached;
        }

        $type   = $this->extractor->getType($className, $propertyName);
        $member = $this->findNativeMember($className, $propertyName);

        if (!$type instanceof Type && $member !== null) {
            $reflectionType = $member->getType();

            // Do not change the mixed fallback for other undocumented accessor types.
            if ($member instanceof ReflectionProperty || $this->isRelativeType($reflectionType, $member->getDeclaringClass() ?? new ReflectionClass($className))) {
                $type = $this->resolveFromReflection($reflectionType);
            }
        }

        if ($type instanceof Type) {
            $declaringClass = $member?->getDeclaringClass() ?? new ReflectionClass($className);
            $type           = $this->resolveRelativeNames($type, $declaringClass, $className);
        }

        // A property without any type metadata must accept null, so the synthetic fallback is
        // nullable. A non-nullable fallback would fabricate type-mismatch errors for null values
        // on properties that never declared a type.
        $resolved = $type instanceof Type ? $this->normalizeType($type) : Type::nullable($this->defaultType);

        $this->storeCachedType($className, $propertyName, $resolved);

        return $resolved;
    }

    /**
     * Finds the native declaration or the parameter of the setter that writes an accessor-only property.
     *
     * @param class-string $className
     */
    private function findNativeMember(string $className, string $propertyName): ReflectionProperty|ReflectionParameter|null
    {
        $class = new ReflectionClass($className);

        if ($class->hasProperty($propertyName)) {
            return $class->getProperty($propertyName);
        }

        // Reflection does not expose a parent's private property on the child. Recover only
        // relative declarations here; other inherited storage still follows the prior fallback.
        for ($parent = $class->getParentClass(); $parent instanceof ReflectionClass; $parent = $parent->getParentClass()) {
            if ($parent->hasProperty($propertyName)) {
                $property = $parent->getProperty($propertyName);

                if ($this->isRelativeType($property->getType(), $property->getDeclaringClass())) {
                    return $property;
                }

                break;
            }
        }

        // Use the same Symfony mutator discovery as the default PropertyAccessor. A magic
        // write, an adder pair or a constructor parameter is not a native accessor declaration.
        $writeInfo = (new ReflectionExtractor())->getWriteInfo($className, $propertyName, [
            'enable_magic_methods_extraction' => ReflectionExtractor::DISALLOW_MAGIC_METHODS,
            'enable_constructor_extraction'   => false,
            'enable_adder_remover_extraction' => false,
        ]);

        if ($writeInfo?->getType() !== PropertyWriteInfo::TYPE_METHOD || !$class->hasMethod($writeInfo->getName())) {
            return null;
        }

        return $class->getMethod($writeInfo->getName())->getParameters()[0] ?? null;
    }

    /** @param ReflectionClass<object> $declaringClass */
    private function isRelativeType(?ReflectionType $type, ReflectionClass $declaringClass): bool
    {
        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $member) {
                if ($this->isRelativeType($member, $declaringClass)) {
                    return true;
                }
            }

            return false;
        }

        if (!$type instanceof ReflectionNamedType) {
            return false;
        }

        // Some PHP versions expose self and parent as their resolved class names. Treat
        // the equivalent explicit names the same way rather than trying to recover spelling.
        $name   = strtolower($type->getName());
        $parent = $declaringClass->getParentClass();

        return in_array($name, ['self', 'parent', 'static'], true)
            || $name === strtolower($declaringClass->getName())
            || ($parent instanceof ReflectionClass && $name === strtolower($parent->getName()));
    }

    /**
     * Replaces the keyword for the own, the parent or the late bound class in a type by the name of that class.
     *
     * A docblock that names the keyword reports it as the keyword on every supported version, and plain
     * reflection does so on some of them and reports the class name on others. A keyword left in place is
     * taken for a class name and fails when it is resolved, so the type is made the same everywhere. Only
     * the shapes the mapper reads a class from are rebuilt, an object, a union of them, which covers a nullable
     * one, and a collection of them.
     *
     * @param Type                    $type        Type as the extractor reported it
     * @param string                  $mappedClass Class the property is read from, which the late bound keyword refers to
     * @param ReflectionClass<object> $context     Class that declares the property, which the keywords for the own and the parent class refer to
     *
     * @return Type The same type with the keywords replaced
     */
    private function resolveRelativeNames(Type $type, ReflectionClass $context, string $mappedClass): Type
    {
        if ($type instanceof UnionType) {
            return Type::union(...array_map(
                fn (Type $member): Type => $this->resolveRelativeNames($member, $context, $mappedClass),
                $type->getTypes(),
            ));
        }

        if ($type instanceof CollectionType) {
            $wrapped = $type->getWrappedType();

            if (!$wrapped instanceof GenericType) {
                return $type;
            }

            return new CollectionType(
                new GenericType(
                    $wrapped->getWrappedType(),
                    ...array_map(
                        fn (Type $variable): Type => $this->resolveRelativeNames($variable, $context, $mappedClass),
                        $wrapped->getVariableTypes(),
                    ),
                ),
                $type->isList(),
            );
        }

        if ($type::class !== ObjectType::class) {
            return $type;
        }

        // PHP keywords are case insensitive and reflection reports the spelling as it was written.
        $name = strtolower($type->getClassName());

        if ($name === 'self') {
            return Type::object($context->getName());
        }

        if ($name === 'static') {
            return Type::object($mappedClass);
        }

        if ($name === 'parent') {
            $parent = $context->getParentClass();

            return ($parent instanceof ReflectionClass) ? Type::object($parent->getName()) : $type;
        }

        return $type;
    }

    /**
     * Normalizes Symfony Type instances to collapse nested unions and propagate nullability.
     *
     * @param Type $type Type extracted from metadata; union instances trigger recursive normalization.
     *
     * @return Type Provided type or its normalized equivalent when unions are involved.
     */
    private function normalizeType(Type $type): Type
    {
        if ($type instanceof UnionType) {
            return $this->normalizeUnionType($type);
        }

        return $type;
    }

    /**
     * Returns a cached type if available.
     *
     * @param class-string $className
     * @param string       $propertyName
     */
    private function getCachedType(string $className, string $propertyName): ?Type
    {
        if (!$this->cache instanceof CacheItemPoolInterface) {
            return null;
        }

        try {
            $item = $this->cache->getItem($this->buildCacheKey($className, $propertyName));
        } catch (CacheInvalidArgumentException) {
            return null;
        }

        if (!$item->isHit()) {
            return null;
        }

        $cached = $item->get();

        return $cached instanceof Type ? $cached : null;
    }

    /**
     * Stores the resolved type in cache when possible.
     *
     * @param class-string $className
     * @param string       $propertyName
     * @param Type         $type
     */
    private function storeCachedType(string $className, string $propertyName, Type $type): void
    {
        if (!$this->cache instanceof CacheItemPoolInterface) {
            return;
        }

        try {
            $item = $this->cache->getItem($this->buildCacheKey($className, $propertyName));
            $item->set($type);
            $this->cache->save($item);
        } catch (CacheInvalidArgumentException) {
            // Intentionally ignored: caching failures must not block type resolution.
        }
    }

    /**
     * Builds a cache key that fulfils PSR-6 requirements.
     *
     * Hashed rather than folded. Replacing backslashes with underscores was lossy: it mapped
     * App\Foo and the legacy class App_Foo onto one key, so with a persistent pool whichever
     * resolved second served the other's types - silently, since a hit cannot be told from a
     * resolve. The property name was passed through verbatim as well, and a PHP identifier may
     * contain characters PSR-6 does not require a pool to accept, so a property named in a
     * non-ASCII alphabet could produce a key the pool is entitled to reject.
     *
     * Hashing settles both: the digest is injective for practical purposes, uses only hexadecimal
     * characters, and has a fixed length that keeps the whole key inside the 64 characters PSR-6
     * guarantees. xxh128 because this is a lookup key, not a security boundary - it is chosen for
     * speed and distribution, and nothing downstream trusts it.
     *
     * @param class-string $className    Class whose property is being resolved.
     * @param string       $propertyName Property being resolved.
     *
     * @return string PSR-6 safe cache key
     */
    private function buildCacheKey(string $className, string $propertyName): string
    {
        return self::CACHE_KEY_PREFIX
            . hash('xxh128', $className . self::CACHE_KEY_SEPARATOR . $propertyName);
    }

    /** Translates a native property or setter type, including nullability. */
    private function resolveFromReflection(?ReflectionType $reflectionType): ?Type
    {
        if ($reflectionType instanceof ReflectionNamedType) {
            return $this->createTypeFromNamedReflection($reflectionType);
        }

        if ($reflectionType instanceof ReflectionUnionType) {
            $types      = [];
            $allowsNull = false;

            foreach ($reflectionType->getTypes() as $innerType) {
                if (!$innerType instanceof ReflectionNamedType) {
                    continue;
                }

                if ($innerType->getName() === 'null') {
                    $allowsNull = true;

                    continue;
                }

                $resolved = $this->createTypeFromNamedReflection($innerType);

                if ($resolved instanceof Type) {
                    $types[] = $resolved;
                }
            }

            if ($types === []) {
                return $allowsNull ? Type::nullable($this->defaultType) : null;
            }

            $union = count($types) === 1 ? $types[0] : Type::union(...$types);

            if ($allowsNull) {
                return Type::nullable($union);
            }

            return $union;
        }

        return null;
    }

    /**
     * Translates a reflected named type into the internal Type representation while preserving nullability.
     *
     * @param ReflectionNamedType $type     Native type declaration; builtin names map to builtin identifiers, class names to object types.
     * @param bool|null           $nullable Overrides the reflection nullability flag when provided; null defers to the reflection metadata.
     *
     * @return Type|null Resolved Type instance or null when the builtin name is unsupported.
     */
    private function createTypeFromNamedReflection(ReflectionNamedType $type, ?bool $nullable = null): ?Type
    {
        $name = $type->getName();

        if ($type->isBuiltin()) {
            $identifier = TypeIdentifier::tryFrom($name);

            // Cannot currently answer null: TypeIdentifier names every builtin a PROPERTY may
            // declare, and self/static/parent are not builtin as far as reflection is concerned.
            // It stays because the mapping is between two independent vocabularies - PHP's and
            // Symfony's - and a builtin added to one before the other is how they diverge.
            if ($identifier === null) {
                return null;
            }

            $resolved = Type::builtin($identifier);
        } else {
            $resolved = Type::object($name);
        }

        $allowsNull = $nullable ?? $type->allowsNull();

        if ($allowsNull) {
            return Type::nullable($resolved);
        }

        return $resolved;
    }

    /**
     * Consolidates union members and ensures nullability is represented via Type::nullable when required.
     *
     * @param UnionType<Type> $type Union derived from metadata; its members are recursively normalized and inspected for null.
     *
     * @return Type Normalized union instance or nullable default when only null remains.
     */
    private function normalizeUnionType(UnionType $type): Type
    {
        $types      = [];
        $allowsNull = false;

        foreach ($type->getTypes() as $inner) {
            if ($this->isNullType($inner)) {
                $allowsNull = true;

                continue;
            }

            $types[] = $this->normalizeType($inner);
        }

        // A union of nothing but null types, which no declaration produces: a bare null is a
        // builtin rather than a union, and every nullable declaration names something beside it.
        // The fallback is the same one a property without type information gets, so a union that
        // did arrive this way would pass its value through rather than reporting every payload as
        // a mismatch.
        if ($types === []) {
            return $allowsNull ? Type::nullable($this->defaultType) : $this->defaultType;
        }

        $union = count($types) === 1 ? $types[0] : Type::union(...$types);

        if ($allowsNull) {
            return Type::nullable($union);
        }

        return $union;
    }

    /**
     * Determines whether a type entry represents the null literal within a union.
     *
     * @param Type $type Candidate inspected while normalizing unions; controls whether nullable wrappers are applied.
     *
     * @return bool True when the type corresponds to the null builtin identifier.
     */
    private function isNullType(Type $type): bool
    {
        return $type instanceof BuiltinType && $type->getTypeIdentifier() === TypeIdentifier::NULL;
    }
}
