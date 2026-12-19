<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\JsonMapper;

use MagicSunday\JsonMapper;
use MagicSunday\Test\Fixtures\EntryPoint\AbstractShape;
use MagicSunday\Test\Fixtures\EntryPoint\Circle;
use MagicSunday\Test\Fixtures\EntryPoint\Shape;
use MagicSunday\Test\Fixtures\EntryPoint\ShapeCollection;
use MagicSunday\Test\Fixtures\EntryPoint\ShapeHolder;
use MagicSunday\Test\Fixtures\EntryPoint\Square;
use MagicSunday\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Mapping a list onto an ABSTRACT element class is the ordinary way to consume a polymorphic API:
 * the class map is handed the whole element and decides which concrete subclass each one becomes.
 * The abstract base is never instantiated - it is only the declared element type - so a guard that
 * refuses it at the entry point breaks exactly the case the class map exists for.
 *
 * @internal
 */
#[CoversClass(JsonMapper::class)]
#[CoversNamespace('MagicSunday\JsonMapper')]
final class PolymorphicCollectionTest extends TestCase
{
    /**
     * Resolves each element to its concrete subclass.
     *
     * @param mixed $value The payload of one element
     *
     * @return class-string Concrete subclass for the element, or the declared base class
     */
    private static function discriminator(mixed $value): string
    {
        if (!is_array($value)) {
            return AbstractShape::class;
        }

        return match ($value['kind'] ?? null) {
            'circle' => Circle::class,
            'square' => Square::class,
            default  => AbstractShape::class,
        };
    }

    #[Test]
    public function itMapsAListOntoAnAbstractElementClassViaTheClassMap(): void
    {
        $result = $this->getJsonMapper([AbstractShape::class => self::discriminator(...)])
            ->map(
                [
                    ['kind' => 'circle', 'name' => 'a', 'radius' => 3],
                    ['kind' => 'square', 'name' => 'b', 'edge' => 4],
                ],
                AbstractShape::class,
                ShapeCollection::class,
            );

        self::assertInstanceOf(ShapeCollection::class, $result);
        self::assertCount(2, $result);
        self::assertInstanceOf(Circle::class, $result[0]);
        self::assertSame(3, $result[0]->radius);
        self::assertInstanceOf(Square::class, $result[1]);
        self::assertSame(4, $result[1]->edge);
    }

    #[Test]
    public function itMapsAListOntoAnAbstractElementClassWithoutACollectionClass(): void
    {
        // The same lane, one argument fewer: a bare array of the abstract element type. The base
        // is still only the element type, still never instantiated.
        $result = $this->getJsonMapper([AbstractShape::class => self::discriminator(...)])
            ->map(
                [
                    ['kind' => 'circle', 'name' => 'a', 'radius' => 3],
                    ['kind' => 'square', 'name' => 'b', 'edge' => 4],
                ],
                AbstractShape::class,
            );

        self::assertIsArray($result);
        self::assertCount(2, $result);
        self::assertContainsOnlyInstancesOf(AbstractShape::class, $result);
        self::assertInstanceOf(Square::class, $result[1]);
    }

    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function itResolvesEachElementOnceAgainstTheRequestedClass(bool $wrap): void
    {
        $rows = [
            ['name' => 'round', 'radius' => 3],
            ['name' => 'square', 'edge' => 4],
        ];
        $seen   = [];
        $mapper = $this->getJsonMapper([
            AbstractShape::class => static function (mixed $payload) use (&$seen): string {
                $seen[] = $payload;

                return is_array($payload) && isset($payload['edge']) ? Square::class : Circle::class;
            },
        ]);
        $result = $mapper->map($rows, AbstractShape::class, $wrap ? ShapeCollection::class : null);

        self::assertSame($rows, $seen);

        if ($wrap) {
            self::assertInstanceOf(ShapeCollection::class, $result);
        } else {
            self::assertIsArray($result);
        }

        self::assertCount(2, $result);
        self::assertInstanceOf(Circle::class, $result[0]);
        self::assertInstanceOf(Square::class, $result[1]);
    }

    #[Test]
    public function itDoesNotResolveTheSelectedClassAgainForANestedObject(): void
    {
        $calls  = 0;
        $mapper = $this->getJsonMapper([
            Shape::class  => Circle::class,
            Circle::class => static function () use (&$calls): string {
                ++$calls;

                return Square::class;
            },
        ]);
        $result = $mapper->map(['shape' => ['name' => 'round']], ShapeHolder::class);

        self::assertInstanceOf(ShapeHolder::class, $result);
        self::assertInstanceOf(Circle::class, $result->shape);
        self::assertSame(0, $calls);
    }
}
