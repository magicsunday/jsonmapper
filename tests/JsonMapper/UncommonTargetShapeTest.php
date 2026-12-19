<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\JsonMapper;

use ArrayIterator;
use MagicSunday\JsonMapper;
use MagicSunday\JsonMapper\Configuration\JsonMapperConfiguration;
use MagicSunday\Test\Classes\Base;
use MagicSunday\Test\Classes\BaseCollection;
use MagicSunday\Test\Fixtures\Shapes\AccessorOnlyHolder;
use MagicSunday\Test\Fixtures\Shapes\NullTypedHolder;
use MagicSunday\Test\Fixtures\Shapes\VariadicConstructorHolder;
use MagicSunday\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

use function array_keys;

/**
 * Shapes a payload or a target can have that the common path never produces: a payload that is
 * traversable rather than an array, keys that are integers rather than names, a property reachable
 * only through its setter, a constructor tail that consumes "the rest", and a property declaring
 * the null type itself. Each is legal, and each takes its own branch through the mapper.
 *
 * @internal
 */
#[CoversClass(JsonMapper::class)]
#[CoversNamespace('MagicSunday\JsonMapper')]
final class UncommonTargetShapeTest extends TestCase
{
    #[Test]
    public function itMapsAPayloadThatIsTraversableRatherThanAnArray(): void
    {
        // Rewindable input iterators contribute their named entries as DTO property values.
        $result = $this->getJsonMapper()->map(
            new ArrayIterator(['name' => 'from an iterator']),
            Base::class,
        );

        self::assertInstanceOf(Base::class, $result);
        self::assertSame('from an iterator', $result->name);
    }

    /** @return array<string, array{class-string<Base>|null}> */
    public static function collectionElementClassProvider(): array
    {
        return [
            'explicit class' => [Base::class],
            'inferred class' => [null],
        ];
    }

    /** @param class-string<Base>|null $elementClass */
    #[Test]
    #[DataProvider('collectionElementClassProvider')]
    public function itMapsKeyedEntriesFromARewindableCollectionPayload(?string $elementClass): void
    {
        $result = $this->getJsonMapper()->mapWithReport(
            new ArrayIterator(['example' => ['name' => 'from a keyed iterator']]),
            $elementClass,
            BaseCollection::class,
        );

        $value = $result->getValue();
        self::assertInstanceOf(BaseCollection::class, $value);
        self::assertSame(['example'], array_keys($value->getArrayCopy()));
        $entry = $value['example'];
        self::assertInstanceOf(Base::class, $entry);
        self::assertSame('from a keyed iterator', $entry->name);
        self::assertFalse($result->getReport()->hasErrors());
    }

    #[Test]
    public function itSkipsPayloadKeysThatAreNotPropertyNames(): void
    {
        // A list handed to a single-object mapping has integer keys, and an integer names no
        // property. Skipped rather than passed on: a name converter and a property lookup both
        // expect a string, and there is nothing to look up anyway.
        //
        // Asserted through a STRICT report, not a lenient map(): a run that stopped skipping the
        // integer key and instead recorded an unknown-property error would leave $name null just
        // the same, so a lenient map() would pin "no crash" rather than "skipped". Strict mode is
        // the discriminator - an integer key routed on would surface there.
        $result = $this->getJsonMapper(config: JsonMapperConfiguration::strict())
            ->mapWithReport(['first', 'second'], Base::class);

        self::assertFalse($result->getReport()->hasErrors(), 'Skipped, not reported as unknown.');

        $mapped = $result->getValue();

        self::assertInstanceOf(Base::class, $mapped);
        self::assertNull($mapped->name, 'And nothing was mapped onto it.');
    }

    #[Test]
    public function itWritesAPropertyThatExistsOnlyAsAnAccessorPair(): void
    {
        // PropertyInfo reports the property because the accessors describe one; reflection finds
        // no property of that name. The write therefore has to go through the setter, and the
        // readonly check that precedes it has to tolerate having no property to inspect.
        $result = $this->getJsonMapper()->map(['label' => 'written'], AccessorOnlyHolder::class);

        self::assertInstanceOf(AccessorOnlyHolder::class, $result);
        self::assertSame('written', $result->getLabel());
    }

    #[Test]
    public function itBuildsAnObjectWhoseConstructorEndsInAVariadic(): void
    {
        // A variadic parameter consumes "the rest", and a JSON object has no key that means that.
        // It is skipped, so the object is built from the parameters that do have names - rather
        // than the mapper inventing an argument for it.
        $result = $this->getJsonMapper()->map(['id' => 7], VariadicConstructorHolder::class);

        self::assertInstanceOf(VariadicConstructorHolder::class, $result);
        self::assertSame(7, $result->id);
        self::assertSame([], $result->tags);
    }

    #[Test]
    public function itAnswersAPropertyDeclaredAsTheNullTypeWithNothing(): void
    {
        // The null type has exactly one value, so there is nothing to convert towards. Answered
        // with null rather than run through the strategy chain, which would report every payload
        // as a mismatch against a type nothing can satisfy.
        $result = $this->getJsonMapper()->mapWithReport(['nothing' => 'anything'], NullTypedHolder::class);

        self::assertFalse($result->getReport()->hasErrors());

        $mapped = $result->getValue();

        self::assertInstanceOf(NullTypedHolder::class, $mapped);
        self::assertNull($mapped->nothing);
    }
}
