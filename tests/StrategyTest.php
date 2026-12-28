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
            ['DATETIME', 'EQUALS', '2021-05-05T10:00:00Z', '2021-05-05T15:45:00+0545', true],
            ['DATETIME', 'NOT_EQUALS', '2021-05-05T10:00:00Z', '2021-05-05T10:00:00+99:99', false],
            ['DATETIME', 'NOT_EQUALS', '2021-05-05T10:00:00Z', '2021-05-05T10:00:00+24:00', false],
            ['DATETIME', 'NOT_EQUALS', '2021-05-05T10:00:00Z', '2021-05-05T10:00:00-05:60', false],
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

    /** rollout-strategies.yaml matchers.invalid_date_vectors */
    public function testOnlyRealDatesAreDates(): void
    {
        $notDates = [
            '2020-13-45', '2020-00-10', '2020-02-30', '2021-02-29', '2020-04-31', '2020-02-30T10:00:00Z',
            '2021-05-05T24:00:00Z', '2021-05-05T10:60:00Z', '2021-05-05T23:59:60Z', '2021-05-05T10:00:00+24:00',
            '2021-05-05T10:00:00+05:75', '2021-05-05T10:00:00+99:99',
        ];
        $dates = ['2020-02-29', '2021-05-05T23:59:59Z', '2021-05-05T10:00:00+23:59'];
        foreach (['DATE', 'DATETIME'] as $type) {
            foreach ($notDates as $supplied) {
                $this->assertFalse(self::strategyMatches($type, 'NOT_EQUALS', ['2000-01-01'], $supplied), $supplied);
            }
            foreach ($dates as $supplied) {
                $this->assertTrue(self::strategyMatches($type, 'NOT_EQUALS', ['2000-01-01'], $supplied), $supplied);
            }
        }
    }

    public function testAnUnknownAttributeTypeNeverMatches(): void
    {
        foreach (['EQUALS', 'NOT_EQUALS', 'EXCLUDES'] as $conditional) {
            $this->assertFalse(self::strategyMatches('FLAVOUR', $conditional, ['tofu'], 'tofu'));
        }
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
            // rollout-strategies.yaml matchers.regex_vectors
            ['^[\w-\.]+$', 'kwong-pastry.co', true],
            ['^[\w-.]+$', 'kwong-pastry.co', true],
            ['^a\_b$', 'a_b', true],
            ['^a[^]b$', "a\nb", true],
            ['^\s$', "\u{a0}", true],
            ['^\s$', "\u{feff}", true],
            ['^\s$', "\u{85}", false],
            ['^a++$', 'aa', false],
            ['^a{2}+$', 'aa', false],
            ['(?i)ling', 'LING', false],
            ['[]', 'a', false],
            ['^[^\S\n]$', ' ', true],
            ['^[^\S\n]$', "\n", false],
            ['^\Z$', 'Z', true],
            ['^\a$', 'a', true],
            ['^\h$', 'h', true],
            ['^[\d-a-c]$', '-', true],
            ['^[\d-a-c]$', 'b', false],
            ['^.$', "\r", false],
            ['^.$', "\u{2028}", false],
            ['^\w$', 'é', false],
            ['é\b', 'é', false],
            ['^[a&&b]$', '&', true],
            ['^a{,2}$', 'a{,2}', true],
            // \p, \P and \k are only letters
            ['^\p{L}$', 'p{L}', true],
            ['^\p{L}$', 'o', false],
            ['^\pL$', 'pL', true],
            ['^\p{2}$', 'pp', true],
            ['^[\p{L}]$', 'L', true],
            ['^[\p{L}]$', 'o', false],
            ['^\P{L}$', 'P{L}', true],
            ['^\P{L}$', '1', false],
            ['^\k$', 'k', true],
            ['^\k<a>$', 'k<a>', true],
            // with a named group, \k is a back reference
            ['^(?<a>x)\k<a>$', 'xx', true],
            // \x and \u without all their hex digits are only letters
            ['^\x$', 'x', true],
            ['^\x4$', 'x4', true],
            ['^\x41$', 'A', true],
            ['^\u$', 'u', true],
            ['^\u12$', 'u12', true],
            ['^\u{2}$', 'uu', true],
            ['^[\u{2}]$', '2', true],
            ['^\\\\u{2}$', '\\uu', true], // after an escaped backslash
            ['^\u0041$', 'A', true],
            // what only PCRE has, or allows
            ['(?>ling)', 'ling', false],
            ['ling(?#orm)', 'ling', false],
            ['(*ACCEPT)', 'ling', false],
            ['(?<=l)*ing', 'ling', false],
            ['^*ling', 'ling', false],
            ['^\x{2}$', 'xx', true],
            // and what both do
            ['^(?<a>l|o)(?=rm|ing)(?!x)(?:.+?)$', 'orm', true],
            ['(?<!l)ing', 'ling', false],
            ['^(?<ab>l|o)\k<ab>$', 'll', true],
            ['^\k[\k]$', 'kk', true],
            ['^(?<a>l)\k$', 'lk', false],
            ["\xff", "\xff", false],
            ['^(l)(i)\2$', 'lii', true],
            // a hyphen beside a set of characters is only a hyphen
            ['^[\w-.]+@omu$', 'ling.ling-kwong@omu', true],
            ['^[\w-\.]+$', 'ling.kwong-', true],
            ['^[.-\w]+$', 'ling.kwong-', true],
            ['^[\w-a-z]$', 'z', true],
            ['^[\w-+-.]$', ',', false],
            ['^[\d+-.]$', ',', true], // + to . is still a range
            ['^[a-c-]+$', 'b-', true],
            ['^[a-c]$', '-', false],
            ['^[-c]$', 'b', false],
            // [] is nothing, [^] is anything and [ is only itself in a class
            ['^[^]$', "\n", true],
            ['[]', 'ling', false],
            ['^[^]]$', 'l]', true],
            ['^[[:alpha:]$', ':', true],
            ['^[^[]$', '[', false],
            ['^[.a\.]$', '.', true],
            ['^[=a=]$', '=', true],
            ['^[\s]$', "\u{feff}", true],
            ['^\s$', "\u{180e}", false],
            ['\S', "\u{a0}\u{3000}\t\v", false],
            ['[\S]', "\u{a0}\u{3000}\t\v", false],
            ['^[^\S]$', "\u{2003}", true],
            ['^\S+$', 'หลิงหลิง', true],
            ['[a', 'a', false],
            ['ling\\', 'ling', false],
        ];
    }

    #[DataProvider('regexes')]
    public function testRegexesAreJavaScripts(string $pattern, string $supplied, bool $expected): void
    {
        $this->assertSame($expected, self::strategyMatches('STRING', 'REGEX', [$pattern], $supplied));
    }

    /**
     * rollout-strategies.yaml matchers.unicode_vectors
     *
     * @return list<array{string, string, string, bool}>
     */
    public static function unicodeStrings(): array
    {
        return [
            ['EQUALS', "\u{e9}", "e\u{301}", false],
            ['NOT_EQUALS', "\u{e9}", "e\u{301}", true],
            ['ENDS_WITH', "\u{e9}", "cafe\u{301}", false],
            ['STARTS_WITH', 'e', "e\u{301}", true],
            ['INCLUDES', "\u{301}", "e\u{301}", true],
        ];
    }

    #[DataProvider('unicodeStrings')]
    public function testEquivalentUnicodeIsNotEqual(
        string $conditional,
        string $value,
        string $supplied,
        bool $expected,
    ): void {
        $this->assertSame($expected, self::strategyMatches('STRING', $conditional, [$value], $supplied));
    }

    /**
     * rollout-strategies.yaml matchers.mixed_regex_vectors
     *
     * @return list<array{list<string>, string, bool}>
     */
    public static function mixedRegexes(): array
    {
        return [
            [['a++', '^orm$'], 'orm', true],
            [['(', '^orm$'], 'orm', true],
            [['[z-a]', '^orm$'], 'ling', false],
        ];
    }

    /** @param list<string> $values */
    #[DataProvider('mixedRegexes')]
    public function testAnInvalidRegexAmongTheValues(array $values, string $supplied, bool $expected): void
    {
        $this->assertSame($expected, self::strategyMatches('STRING', 'REGEX', $values, $supplied));
        $this->assertSame($expected, self::strategyMatches('STRING', 'REGEX', array_reverse($values), $supplied));
    }

    /**
     * rollout-strategies.yaml matchers.mixed_ip_vectors
     *
     * @return list<array{string, list<string>, string, bool}>
     */
    public static function mixedIps(): array
    {
        return [
            ['EQUALS', ['2001:db8::/32', '10.0.0.0/8'], '10.1.1.1', true],
            ['INCLUDES', ['10.0.0.0/33', '10.0.0.0/8'], '10.1.1.1', true],
            ['EQUALS', ['2001:db8::/32', '10.0.0.0/8'], '8.8.8.8', false],
            ['NOT_EQUALS', ['2001:db8::/32', '10.0.0.0/8'], '8.8.8.8', false],
            ['EXCLUDES', ['10.0.0.0/33', '10.0.0.0/8'], '8.8.8.8', false],
        ];
    }

    /** @param list<string> $values */
    #[DataProvider('mixedIps')]
    public function testAnInvalidIpAmongTheValues(
        string $conditional,
        array $values,
        string $supplied,
        bool $expected,
    ): void {
        $this->assertSame($expected, self::strategyMatches('IP_ADDRESS', $conditional, $values, $supplied));
        $this->assertSame(
            $expected,
            self::strategyMatches('IP_ADDRESS', $conditional, array_reverse($values), $supplied),
        );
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
            // rollout-strategies.yaml vectors: build metadata, and alternatives that are any version
            ['^1.2+build', '1.3.0', true],
            ['^1.2+build', '2.0.0', false],
            ['* || >=1.2.3-beta', '1.2.3-beta', false],
            ['>=0.0.0 || >=1.2.3-beta', '1.2.3-beta', false],
            ['>=1.2.3-beta || ^3.0.0', '1.2.3-beta', true],
            // more than the largest number a version can have
            ['^9007199254740992', '1.2.3', null],
            ['^99999999999999999999', '1.2.3', null],
            ['~1.99999999999999999999', '1.2.3', null],
            ['<=1.2.99999999999999999999', '1.2.3', null],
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
