<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\JsonMapper\Value;

use MagicSunday\JsonMapper\Context\MappingContext;
use MagicSunday\JsonMapper\Exception\ReadonlyPropertyException;
use MagicSunday\JsonMapper\Exception\RefusedValueType;
use MagicSunday\JsonMapper\Exception\TypeMismatchException;
use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\PropertyAccess\Exception\InvalidTypeException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

use function call_user_func_array;
use function count;
use function is_array;
use function is_callable;
use function is_int;
use function method_exists;
use function ucfirst;

/**
 * Writes one already-converted value to a target without owning traversal or error collection.
 *
 * @internal
 */
final readonly class PropertyWriter
{
    public function __construct(private PropertyAccessorInterface $accessor)
    {
    }

    /**
     * Sets a property value.
     *
     * @param object         $entity  Object being hydrated.
     * @param string         $name    Property name to write.
     * @param mixed          $value   Converted value to assign.
     * @param MappingContext $context Mapping context providing the path only on failure.
     *
     * @throws ReadonlyPropertyException When the target property cannot be written after construction.
     * @throws TypeMismatchException     When the target's declared type refuses the converted value.
     */
    public function write(
        object $entity,
        string $name,
        mixed $value,
        MappingContext $context,
    ): void {
        $reflectionProperty = $this->getReflectionProperty($entity::class, $name);

        if ($reflectionProperty instanceof ReflectionProperty && $reflectionProperty->isReadOnly()) {
            throw new ReadonlyPropertyException(
                $context->getPath(),
                $name,
                $entity::class
            );
        }

        // A variadic setter is spread-called directly - the accessor would pass the array as a
        // single argument instead of unpacking it. No TypeError is caught around the call: the
        // elements are already converted to the resolved element type, so an argument-type refusal
        // here means the property's docblock element type and the setter's parameter type disagree
        // - a defect in the DTO, not the payload - and it propagates loudly like the setter-body
        // TypeError the accessor lane below also lets through, rather than being reported against a
        // value that satisfied the type the pipeline converted it to.
        if (is_array($value)) {
            $methodName = 'set' . ucfirst($name);

            if (method_exists($entity, $methodName)) {
                $method     = new ReflectionMethod($entity, $methodName);
                $parameters = $method->getParameters();

                if ((count($parameters) === 1) && $parameters[0]->isVariadic()) {
                    $callable = [$entity, $methodName];

                    if (is_callable($callable)) {
                        // A positional argument may not follow a named one, so the integer keys of a
                        // collected map go first. In a variadic parameter a key can only be a
                        // position or a name, which is all the spread can carry.
                        $positional = [];
                        $named      = [];

                        foreach ($value as $variadicKey => $variadicValue) {
                            if (is_int($variadicKey)) {
                                $positional[] = $variadicValue;
                            } else {
                                $named[$variadicKey] = $variadicValue;
                            }
                        }

                        call_user_func_array($callable, [...$positional, ...$named]);
                    }

                    return;
                }
            }
        }

        // The write is the one step the conversion pipeline does not decide. It converts against
        // the type the resolver could derive, and that is not always the type the target declares:
        // an intersection is modelled by neither PropertyInfo nor the reflection fallback, so it
        // resolves to nullable mixed, which accepts every payload and leaves the property to refuse
        // it. That refusal reaches the accessor as a native TypeError, which it wraps into an
        // InvalidTypeException carrying the refused type - accurate even when the write went through
        // a setter whose parameter type differs from the backing property, or when there is no
        // backing property to reflect at all (a property exposed only through an accessor pair).
        //
        // Only the accessor's own InvalidTypeException is caught. A raw TypeError raised INSIDE a
        // consumer's setter body is deliberately left to propagate: it is a bug in that setter, not
        // a payload type mismatch, and reporting it as one would blame a possibly-valid value and,
        // in report mode, bury the real fault.
        try {
            $this->accessor->setValue($entity, $name, $value);
        } catch (InvalidTypeException $exception) {
            throw new TypeMismatchException($context->getPath(), $exception->expectedType, RefusedValueType::describe($value));
        }
    }

    /**
     * Returns the specified reflection property.
     *
     * @param class-string $className    Fully qualified class containing the property definition.
     * @param string       $propertyName Property name resolved on the reflected class.
     *
     * @return ReflectionProperty|null Reflection property instance when the property exists, null otherwise.
     */
    private function getReflectionProperty(string $className, string $propertyName): ?ReflectionProperty
    {
        try {
            return new ReflectionProperty($className, $propertyName);
        } catch (ReflectionException) {
            return null;
        }
    }
}
