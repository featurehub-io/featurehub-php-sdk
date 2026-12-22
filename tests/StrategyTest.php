<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\FeatureContext;
use FeatureHub\Sdk\Strategy\ApplyFeature;
use FeatureHub\Sdk\Strategy\JsValue;
use FeatureHub\Sdk\Strategy\SemVer;
use FeatureHub\Sdk\Strategy\SemVerRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** what the golden fixture does not cover */
final class StrategyTest extends TestCase
{
    /** @param list<mixed> $values */
    private static function strategyMatches(string $type, string $conditional, array $values, mixed $supplied): bool
    {
        $attribute = ['fieldName' => 'f', 'type' => $type, 'conditional' => $conditional, 'values' => $values];

        return ApplyFeature::apply(
            [['id' => 's', 'attributes' => [$attribute]]],
            'fv',
            new FeatureContext(['f' => $supplied]),
        ) !== null;
    }

    public function testAnEmptyStrategyIsSkipped(): void
    {
        $applied = ApplyFeature::apply(
            [['id' => 'empty'], ['id' => 'all', 'percentage' => 1000000, 'value' => 'ormkorn']],
            'fv',
            new FeatureContext(['userkey' => 'ling']),
        );
        $this->assertSame('all', $applied?->strategyId);
    }

    /**
     * rollout-strategies.yaml matchers.utc_vectors; phpunit.xml sets a time zone other than UTC
     *
     * @return list<array{string, string, string, string|int, bool}>
     */
    public static function utcVectors(): array
    {
        return [
            ['DATETIME', 'EQUALS', '2021-05-05T10:00:00Z', '2021-05-05T10:00:00', true],
            ['DATETIME', 'EQUALS', '2021-05-05T10:00:00', '2021-05-05T10:00:00Z', true],
            ['DATETIME', 'GREATER', '2021-05-05T10:00:00Z', '2021-05-05T10:00:01.5', true],
            ['DATE', 'EQUALS', '2020-06-15', '2020-06-15T23:30:00', true],
            ['DATETIME', 'EQUALS', '2021-05-05T10:00:00Z', '2021-05-05 10:00:00Z', false],
            ['DATE', 'EQUALS', '2020-06-15', 1592179200000, false],
            ['DATE', 'NOT_EQUALS', '2020-06-15', '2020-02-30', false],
        ];
    }

    #[DataProvider('utcVectors')]
    public function testDateTimesAreUtc(
        string $type,
        string $conditional,
        string $value,
        string|int $supplied,
        bool $expected,
    ): void {
        $this->assertSame($expected, self::strategyMatches($type, $conditional, [$value], $supplied));
    }

    /** @return list<array{string, string, bool}> */
    public static function regexes(): array
    {
        return [
            ['^\u0e2b', 'หลิงหลิง', true],
            ['^.{3}$', '鄺玲玲', true],
            ['\d', '๑', false], // only ASCII digits
            ['a$', "a\n", false],
            ['omu/co', 'at omu/co', true],
            ['\/', '/', true],
            ['\A', 'A', true], // means nothing in JavaScript
            ['(', '(', false],
        ];
    }

    #[DataProvider('regexes')]
    public function testRegexesAreJavaScripts(string $pattern, string $supplied, bool $expected): void
    {
        $this->assertSame($expected, self::strategyMatches('STRING', 'REGEX', [$pattern], $supplied));
    }

    public function testNumbersAsStrings(): void
    {
        $expected = [
            '1' => 1.0, '-16746.43' => -16746.43, '0.1' => 0.1, '0.000001' => 0.000001, '1.5e-7' => 1.5e-7,
            '100000000000000000000' => 1e20, '1e+21' => 1e21, '123456789012345680' => 123456789012345680.0,
            '0' => -0.0, 'Infinity' => INF, 'NaN' => NAN,
        ];
        foreach ($expected as $string => $float) {
            $this->assertSame((string) $string, JsValue::toString($float));
        }
    }

    /** @return list<array{string, string, bool|null}> null for a range that is not valid */
    public static function ranges(): array
    {
        return [
            ['', '1.2.3', true],
            ['*', '1.2.3-beta', false],
            ['~1.2.3', '1.2.9', true],
            ['~1.2.3', '1.3.0', false],
            ['~1', '1.9.0', true],
            ['^0.2.3', '0.3.0', false],
            ['^0.0.3', '0.0.4', false],
            ['^0.x', '0.9.0', true],
            ['>1.2', '1.2.9', false],
            ['>1.2', '1.3.0', true],
            ['<=1.2', '1.2.9', true],
            ['> 1.2.3 < 2', '1.9.0', true],
            ['1.2 - 2', '2.9.9', true],
            ['1.2.3 - 2.3.4', '2.3.5', false],
            ['<x', '0.0.0', false],
            ['^1.2.3-beta.2', '1.2.3-beta.10', true],
            ['^1.2.3-beta.2', '1.2.4-beta.10', false],
            ['tofu', '1.2.3', null],
            ['1.2.3.4', '1.2.3', null],
            ['1.x || tofu', '1.2.3', null],
        ];
    }

    #[DataProvider('ranges')]
    public function testSemVerRanges(string $range, string $version, ?bool $expected): void
    {
        $version = SemVer::tryParse($version);
        $this->assertNotNull($version);
        $this->assertSame($expected, SemVerRange::tryParse($range)?->test($version));
    }

    public function testContextsWithoutAKnownAttributeTypeDoNotMatch(): void
    {
        $this->assertFalse(self::strategyMatches('CHAR-SIU', 'EQUALS', ['x'], 'x'));
        $this->assertFalse(self::strategyMatches('STRING', 'JUAD', ['x'], 'x'));
    }
}
