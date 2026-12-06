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
use MagicSunday\Test\Classes\UnknownKeyUnionHolder;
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
}
