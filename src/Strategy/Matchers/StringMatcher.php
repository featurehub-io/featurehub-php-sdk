<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Strategy\Conditional;
use FeatureHub\Sdk\Strategy\JsValue;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

/**
 * @internal
 */
class StringMatcher implements StrategyMatcher
{
    public function convert(string|int|float|bool $supplied): ?string
    {
        return JsValue::toString($supplied);
    }

    public function match(mixed $supplied, Conditional $conditional, array $values): bool
    {
        assert(is_string($supplied));
        foreach ($values as $value) {
            if (self::satisfies($supplied, $conditional, $this->value($value))) {
                return !$conditional->isExclusion();
            }
        }

        return $conditional->isExclusion();
    }

    /** one of the attribute's values, as a string to compare with */
    protected function value(string|int|float|bool $value): string
    {
        return JsValue::toString($value);
    }

    private static function satisfies(string $supplied, Conditional $conditional, string $value): bool
    {
        return match ($conditional) {
            Conditional::Equals, Conditional::NotEquals => $supplied === $value,
            Conditional::StartsWith => str_starts_with($supplied, $value),
            Conditional::EndsWith => str_ends_with($supplied, $value),
            Conditional::Includes, Conditional::Excludes => str_contains($supplied, $value),
            Conditional::Regex => self::found($value, $supplied),
            default => $conditional->ordered(self::compare($supplied, $value)),
        };
    }

    /** by UTF-16 code unit, as the other SDKs order strings */
    private static function compare(string $a, string $b): int
    {
        return strcmp(mb_convert_encoding($a, 'UTF-16BE', 'UTF-8'), mb_convert_encoding($b, 'UTF-16BE', 'UTF-8'));
    }

    /**
     * Whether an ECMAScript regular expression is found anywhere in the text. One that is not valid never is.
     */
    private static function found(string $pattern, string $text): bool
    {
        // what JavaScript writes differently: \uXXXX, \v (only a vertical tab), and letters with no meaning after a
        // backslash, some of which PCRE gives one
        $pattern = preg_replace_callback(
            '/\\\\(u[0-9a-fA-F]{4}|.)/s',
            fn (array $m) => match (true) {
                strlen($m[1]) === 5 => '\x{' . substr($m[1], 1) . '}',
                $m[1] === 'v' => '\x0b',
                ctype_alpha($m[1]) && !str_contains('bBdDwWsSnrtfcxk', $m[1]) => $m[1],
                default => $m[0],
            },
            $pattern,
        );

        // (*UTF) rather than the u modifier, which would make \d and \w match more than ASCII. The delimiter cannot
        // be in a sensible pattern; where it is, the pattern is not valid
        return @preg_match("\x01(*UTF)(*ANYCRLF)$pattern\x01D", $text) === 1;
    }
}
