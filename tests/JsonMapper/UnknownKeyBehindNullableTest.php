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
use MagicSunday\JsonMapper\Context\MappingError;
use MagicSunday\Test\Classes\UnknownKeyDetail;
use MagicSunday\Test\Classes\UnknownKeyNullableHolder;
use MagicSunday\Test\Classes\UnknownKeyPlainHolder;
use MagicSunday\Test\Classes\UnknownKeyTwoObjectsHolder;
use MagicSunday\Test\Classes\UnknownKeyUnionHolder;
use MagicSunday\Test\Classes\UnknownKeyWideMember;
use MagicSunday\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

use function array_map;
use function get_object_vars;

/**
 * An unknown key in a nested object is judged the same behind a plain, a nullable and a union property.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/MIT
 * @link    https://github.com/magicsunday/jsonmapper/
 *
 * @internal
 */
#[CoversClass(JsonMapper::class)]
#[CoversNamespace('MagicSunday\JsonMapper')]
final class UnknownKeyBehindNullableTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function holderProvider(): array
    {
        return [
            'plain'    => [UnknownKeyPlainHolder::class],
            'nullable' => [UnknownKeyNullableHolder::class],
            'union'    => [UnknownKeyUnionHolder::class],
        ];
    }

    /**
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('holderProvider')]
    public function itKeepsTheObjectAndReportsTheUnknownKey(string $className): void
    {
        $result = $this->getJsonMapper(config: JsonMapperConfiguration::strict())->mapWithReport(
            ['d' => ['a' => 'x', 'extra' => 1]],
            $className,
        );

        $holder = $result->getValue();

        self::assertInstanceOf($className, $holder);

        $detail = get_object_vars($holder)['d'] ?? null;

        self::assertInstanceOf(UnknownKeyDetail::class, $detail);
        self::assertSame('x', $detail->a);

        $records = array_map(
            static fn (MappingError $error): string => $error->getPath() . ' ' . $error->getMessage(),
            $result->getReport()->getErrors(),
        );

        self::assertCount(1, $records);
        self::assertStringStartsWith('$.d.extra ', $records[0]);
        self::assertStringContainsString('Unknown property', $records[0]);
    }

    /**
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('holderProvider')]
    public function itKeepsTheObjectWithoutARecordWhenUnknownKeysAreIgnored(string $className): void
    {
        $configuration = JsonMapperConfiguration::lenient()->withIgnoreUnknownProperties(true);

        $result = $this->getJsonMapper(config: $configuration)->mapWithReport(
            ['d' => ['a' => 'x', 'extra' => 1]],
            $className,
        );

        $holder = $result->getValue();

        self::assertInstanceOf($className, $holder);

        $detail = get_object_vars($holder)['d'] ?? null;

        self::assertInstanceOf(UnknownKeyDetail::class, $detail);
        self::assertSame('x', $detail->a);
        self::assertSame([], $result->getReport()->getErrors());
    }

    /**
     * @return array<string, array{JsonMapperConfiguration}>
     */
    public static function configurationProvider(): array
    {
        return [
            'strict'  => [JsonMapperConfiguration::strict()],
            'lenient' => [JsonMapperConfiguration::lenient()],
        ];
    }

    #[Test]
    #[DataProvider('configurationProvider')]
    public function itKeepsTheMemberThatDeclaresTheKeyWhenSeveralObjectsCompete(
        JsonMapperConfiguration $configuration,
    ): void {
        $result = $this->getJsonMapper(config: $configuration)->mapWithReport(
            ['d' => ['a' => 'x', 'extra' => 1]],
            UnknownKeyTwoObjectsHolder::class,
        );

        $holder = $result->getValue();

        self::assertInstanceOf(UnknownKeyTwoObjectsHolder::class, $holder);
        self::assertInstanceOf(UnknownKeyWideMember::class, $holder->d);
        self::assertSame(1, $holder->d->extra);
        self::assertSame([], $result->getReport()->getErrors());
    }

    #[Test]
    public function itKeepsTheObjectWhenTheTrialWindowRefusesTheUnknownKeys(): void
    {
        $result = $this->getJsonMapper(config: JsonMapperConfiguration::strict()->withMaxErrors(1))->mapWithReport(
            ['d' => ['a' => 'x', 'first' => 1, 'second' => 2, 'third' => 3]],
            UnknownKeyUnionHolder::class,
        );

        $holder = $result->getValue();

        self::assertInstanceOf(UnknownKeyUnionHolder::class, $holder);
        self::assertInstanceOf(UnknownKeyDetail::class, $holder->d);
        self::assertSame('x', $holder->d->a);

        $errors = $result->getReport()->getErrors();

        self::assertCount(1, $errors);
        self::assertSame('$.d.first', $errors[0]->getPath());
    }
}
