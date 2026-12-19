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
use MagicSunday\JsonMapper\Configuration\JsonMapperConfiguration;
use MagicSunday\JsonMapper\Converter\PropertyNameConverterInterface;
use MagicSunday\Test\Fixtures\Shapes\FirstShapeChoice;
use MagicSunday\Test\Fixtures\Shapes\SecondShapeChoice;
use MagicSunday\Test\Fixtures\Shapes\ShapeChoiceHolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonMapper::class)]
#[CoversNamespace('MagicSunday\JsonMapper')]
final class UnionShapePreferenceTest extends TestCase
{
    #[Test]
    public function itPrefersTheLoadedOrdinaryDtoWithAllRequiredKeys(): void
    {
        $result = $this->strictMapper()->mapWithReport(
            ['choice' => ['label' => 'present through the alias']],
            ShapeChoiceHolder::class,
        );

        self::assertSame(0, $result->getReport()->getErrorCount());
        $holder = $result->getValue();
        self::assertInstanceOf(ShapeChoiceHolder::class, $holder);
        self::assertInstanceOf(SecondShapeChoice::class, $holder->choice);
        self::assertSame('present through the alias', $holder->choice->name);
    }

    #[Test]
    public function itKeepsTheOriginalOrderWhenBothShapesAreComplete(): void
    {
        $holder = $this->strictMapper()->map(
            ['choice' => ['name' => 'name', 'detail' => 'set']],
            ShapeChoiceHolder::class,
        );

        self::assertInstanceOf(ShapeChoiceHolder::class, $holder);
        self::assertInstanceOf(FirstShapeChoice::class, $holder->choice);
        self::assertSame('set', $holder->choice->detail);
    }

    #[Test]
    public function itDoesNotSpeculativelyCallACustomNameConverter(): void
    {
        $converter = new class implements PropertyNameConverterInterface {
            /** @var list<string> */
            public array $seen = [];

            public function convert(string $name): string
            {
                $this->seen[] = $name;

                return $name;
            }
        };

        $result = $this->strictMapper($converter)->mapWithReport(
            ['choice' => ['name' => 'still first']],
            ShapeChoiceHolder::class,
        );

        self::assertSame(['choice', 'name'], $converter->seen);
        $holder = $result->getValue();
        self::assertInstanceOf(ShapeChoiceHolder::class, $holder);
        self::assertInstanceOf(FirstShapeChoice::class, $holder->choice);
        self::assertSame(1, $result->getReport()->getErrorCount());
    }

    #[Test]
    public function itConstructsOnlyTheSelectedMemberAtEachLevelOfASmallNestedRecord(): void
    {
        $mapper                         = $this->strictMapper();
        FirstShapeChoice::$constructed  = 0;
        SecondShapeChoice::$constructed = 0;

        $holder = $mapper->map(
            ['choice' => ['name' => 'parent', 'child' => ['name' => 'child', 'child' => ['name' => 'leaf']]]],
            ShapeChoiceHolder::class,
        );

        self::assertInstanceOf(ShapeChoiceHolder::class, $holder);
        self::assertInstanceOf(SecondShapeChoice::class, $holder->choice);
        self::assertSame('leaf', $holder->choice->child?->child?->name);
        self::assertSame(0, FirstShapeChoice::$constructed);
        self::assertSame(3, SecondShapeChoice::$constructed);
    }

    private function strictMapper(?PropertyNameConverterInterface $converter = null): JsonMapper
    {
        // The mapper never loads an unused class merely to rank it.
        self::assertTrue(class_exists(FirstShapeChoice::class));
        self::assertTrue(class_exists(SecondShapeChoice::class));

        return JsonMapper::createWithDefaults(nameConverter: $converter, config: JsonMapperConfiguration::strict());
    }
}
