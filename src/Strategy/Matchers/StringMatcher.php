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
    /** what \s matches in JavaScript, and everything else, for use in a character class */
    private const SPACES = '\x09-\x0d\x20\x{a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}'
        . '\x{feff}';
    private const NOT_SPACES = '\x{0}-\x08\x0e-\x1f\x21-\x{9f}\x{a1}-\x{167f}\x{1681}-\x{1fff}\x{200b}-\x{2027}'
        . '\x{202a}-\x{202e}\x{2030}-\x{205e}\x{2060}-\x{2fff}\x{3001}-\x{fefe}\x{ff00}-\x{10ffff}';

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
        $pattern = self::toPcre($pattern);

        // (*UTF) rather than the u modifier, which would make \d and \w match more than ASCII. The delimiter cannot
        // be in a sensible pattern; where it is, the pattern is not valid
        return @preg_match("\x01(*UTF)(*ANYCRLF)$pattern\x01D", $text) === 1;
    }

    /** Rewrites what PCRE reads differently from JavaScript, or refuses */
    private static function toPcre(string $pattern): string
    {
        preg_match_all('/\\\\(?:u[0-9a-fA-F]{4}|.)|./su', $pattern, $matches);
        $tokens = $matches[0];
        $pcre = '';
        while (($token = array_shift($tokens)) !== null) {
            if ($token !== '[') {
                $pcre .= self::escapeToPcre($token, false);
                continue;
            }

            $negated = ($tokens[0] ?? null) === '^';
            if ($negated) {
                array_shift($tokens);
            }
            if (($tokens[0] ?? null) === ']') {
                // [] is nothing and [^] is anything, where PCRE takes the ] to be in the class
                array_shift($tokens);
                $pcre .= $negated ? '[\x{0}-\x{10ffff}]' : '(?!)';
                continue;
            }
            $pcre .= ($negated ? '[^' : '[') . self::classToPcre($tokens);
        }

        return $pcre;
    }

    /**
     * The rest of a character class, up to and including its ], which is taken from the tokens.
     *
     * @param list<string> $tokens
     */
    private static function classToPcre(array &$tokens): string
    {
        $pcre = '';
        while (($from = array_shift($tokens)) !== null) {
            if ($from === ']') {
                return $pcre . ']';
            }
            $pcre .= self::escapeToPcre($from, true);
            if (($tokens[0] ?? null) === '-' && ($tokens[1] ?? ']') !== ']') {
                [, $to] = array_splice($tokens, 0, 2);
                // not a range if either side is a set of characters, as in [\w-.]: PCRE refuses that
                $isRange = array_intersect([$from, $to], ['\d', '\D', '\w', '\W', '\s', '\S']) === [];
                $pcre .= ($isRange ? '-' : '\-') . self::escapeToPcre($to, true);
            }
        }

        return $pcre;
    }

    private static function escapeToPcre(string $token, bool $inClass): string
    {
        return match (true) {
            // only themselves in a class, where PCRE has [:alpha:], [.a.] and [=a=]
            $inClass && in_array($token, ['[', '-', ':', '.', '='], true) => '\\' . $token,
            $token[0] !== '\\' || $token === '\\' => $token,
            // \uXXXX
            strlen($token) === 6 => '\x{' . substr($token, 2) . '}',
            $token === '\s' => $inClass ? self::SPACES : '[' . self::SPACES . ']',
            $token === '\S' => $inClass ? self::NOT_SPACES : '[' . self::NOT_SPACES . ']',
            // only a vertical tab
            $token === '\v' => '\x0b',
            // letters with no meaning after a backslash, some of which PCRE gives one
            ctype_alpha($token[1]) && !str_contains('bBdDwWnrtfcxk', $token[1]) => $token[1],
            default => $token,
        };
    }
}
