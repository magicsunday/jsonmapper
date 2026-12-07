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
use MagicSunday\Test\Classes\UnknownKeyArrayHolder;
use MagicSunday\Test\Classes\UnknownKeyBoolHolder;
use MagicSunday\Test\Classes\UnknownKeyDetail;
use MagicSunday\Test\Classes\UnknownKeyFalseHolder;
use MagicSunday\Test\Classes\UnknownKeyFloatHolder;
use MagicSunday\Test\Classes\UnknownKeyInnerWide;
use MagicSunday\Test\Classes\UnknownKeyListOfUnionHolder;
use MagicSunday\Test\Classes\UnknownKeyNestedHolder;
use MagicSunday\Test\Classes\UnknownKeyNullableHolder;
use MagicSunday\Test\Classes\UnknownKeyOuterHolder;
use MagicSunday\Test\Classes\UnknownKeyOuterWide;
use MagicSunday\Test\Classes\UnknownKeyPlainHolder;
use MagicSunday\Test\Classes\UnknownKeyStringHolder;
use MagicSunday\Test\Classes\UnknownKeyTrueHolder;
use MagicSunday\Test\Classes\UnknownKeyTwoListsHolder;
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
use function is_array;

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
            'float'    => [UnknownKeyFloatHolder::class],
            'string'   => [UnknownKeyStringHolder::class],
            'bool'     => [UnknownKeyBoolHolder::class],
            'false'    => [UnknownKeyFalseHolder::class],
            'true'     => [UnknownKeyTrueHolder::class],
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
     * @return array<string, array{class-string, array<string, mixed>, JsonMapperConfiguration}>
     */
    public static function competingMembersProvider(): array
    {
        $object = ['d' => ['a' => 'x', 'extra' => 1]];
        $list   = ['d' => [['a' => 'x', 'extra' => 1]]];
        $cases  = [];

        foreach (['strict' => JsonMapperConfiguration::strict(), 'lenient' => JsonMapperConfiguration::lenient()] as $mode => $configuration) {
            $cases['two objects, ' . $mode]   = [UnknownKeyTwoObjectsHolder::class, $object, $configuration];
            $cases['two lists, ' . $mode]     = [UnknownKeyTwoListsHolder::class, $list, $configuration];
            $cases['list of union, ' . $mode] = [UnknownKeyListOfUnionHolder::class, $list, $configuration];
        }

        return $cases;
    }

    /**
     * @param class-string         $className
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('competingMembersProvider')]
    public function itKeepsTheMemberThatDeclaresTheKeyWhenSeveralObjectsCompete(
        string $className,
        array $payload,
        JsonMapperConfiguration $configuration,
    ): void {
        $result = $this->getJsonMapper(config: $configuration)->mapWithReport($payload, $className);

        $holder = $result->getValue();

        self::assertInstanceOf($className, $holder);

        $value  = get_object_vars($holder)['d'] ?? null;
        $member = is_array($value) ? ($value[0] ?? null) : $value;

        self::assertInstanceOf(UnknownKeyWideMember::class, $member);
        self::assertSame(1, $member->extra);
        self::assertSame([], $result->getReport()->getErrors());
    }

    #[Test]
    public function itJudgesTheOuterUnionAfterAnInnerUnionOfCompetingObjectsWasTried(): void
    {
        // The inner union competes for its key and so rejects a member for an unknown key. The outer
        // union holds a single object, so the unknown key of that object, filed after the inner trial
        // ended, must still leave it acceptable.
        $result = $this->getJsonMapper(config: JsonMapperConfiguration::strict())->mapWithReport(
            ['d' => ['d' => ['a' => 'x', 'extra' => 1], 'stray' => 1]],
            UnknownKeyNestedHolder::class,
        );

        $holder = $result->getValue();

        self::assertInstanceOf(UnknownKeyNestedHolder::class, $holder);
        self::assertInstanceOf(UnknownKeyTwoObjectsHolder::class, $holder->d);
        self::assertInstanceOf(UnknownKeyWideMember::class, $holder->d->d);

        $errors = $result->getReport()->getErrors();

        self::assertCount(1, $errors);
        self::assertSame('$.d.stray', $errors[0]->getPath());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function errorCeilingProvider(): array
    {
        return [
            'ceiling of one' => [1],
            'ceiling of two' => [2],
            'large ceiling'  => [100],
        ];
    }

    #[Test]
    #[DataProvider('errorCeilingProvider')]
    public function itKeepsTheMemberThatDeclaresTheKeyWhateverTheErrorCeilingIs(int $ceiling): void
    {
        // The inner union holds a single object, but it sits below a union of competing objects.
        // A failure that the full window refuses must be judged with the rule of the outer union.
        $configuration = JsonMapperConfiguration::strict()->withMaxErrors($ceiling);

        $result = $this->getJsonMapper(config: $configuration)->mapWithReport(
            ['d' => ['n' => ['x' => [], 'extra' => 1]]],
            UnknownKeyOuterHolder::class,
        );

        $holder = $result->getValue();

        self::assertInstanceOf(UnknownKeyOuterHolder::class, $holder);
        self::assertInstanceOf(UnknownKeyOuterWide::class, $holder->d);
        self::assertInstanceOf(UnknownKeyInnerWide::class, $holder->d->n);
        self::assertSame(1, $holder->d->n->extra);
    }

    #[Test]
    #[DataProvider('ignoringAndReportingProvider')]
    public function itKeepsTheArrayMemberThatCanTakeThePayloadAsItIs(JsonMapperConfiguration $configuration): void
    {
        $result = $this->getJsonMapper(config: $configuration)->mapWithReport(
            ['d' => ['a' => 'x', 'extra' => 1]],
            UnknownKeyArrayHolder::class,
        );

        $holder = $result->getValue();

        self::assertInstanceOf(UnknownKeyArrayHolder::class, $holder);
        self::assertSame(['a' => 'x', 'extra' => 1], $holder->d);
        self::assertSame([], $result->getReport()->getErrors());
    }

    /**
     * @return array<string, array{JsonMapperConfiguration}>
     */
    public static function ignoringAndReportingProvider(): array
    {
        return [
            'strict'  => [JsonMapperConfiguration::strict()],
            'lenient' => [JsonMapperConfiguration::lenient()],
        ];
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
