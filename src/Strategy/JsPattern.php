<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * Translates a JavaScript regular expression, without flags, to one PCRE reads the same way.
 *
 * @internal
 */
final class JsPattern
{
    /** what \s matches in JavaScript, and everything else, for use in a character class */
    private const SPACES = '\x09-\x0d\x20\x{a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}'
        . '\x{feff}';
    private const NOT_SPACES = '\x{0}-\x08\x0e-\x1f\x21-\x{9f}\x{a1}-\x{167f}\x{1681}-\x{1fff}\x{200b}-\x{2027}'
        . '\x{202a}-\x{202e}\x{2030}-\x{205e}\x{2060}-\x{2fff}\x{3001}-\x{fefe}\x{ff00}-\x{10ffff}';

    private const ESCAPE = '\\\\(?:u[0-9a-fA-F]{4}|x[0-9a-fA-F]{2}|c[a-zA-Z]|k<[^>]+>|.)';

    private const NAMED_GROUP = '\(\?<[\p{L}_$][\p{L}\p{N}_$]*>';

    private const TOKENS = '/' . self::ESCAPE
        . '|' . self::NAMED_GROUP . '|\((?:\?(?:[:=!]|<[=!]|[ims]*(?:-[ims]+)?:)|(?![?*]))' // the start of a group
        . '|(?:[*+?]|\{\d+(?:,\d*)?\})\??' // a quantifier
        . '|./su';

    private const CLASS_TOKENS = '/' . self::ESCAPE . '|./su';

    /**
     * @return string|null null if it is not valid, though PCRE will find other things wrong with one that is not
     */
    public static function toPcre(string $pattern): ?string
    {
        if (preg_match('/' . self::NAMED_GROUP . '/u', $pattern) !== 1) {
            // without a named group \k is the letter k, and with one it must name it
            $pattern = preg_replace_callback('/\\\\./su', fn ($m) => $m[0] === '\k' ? 'k' : $m[0], $pattern);
            if ($pattern === null) {
                return null; // not UTF-8
            }
        }

        $pcre = '';
        $groups = []; // whether each open one can be repeated
        $repeatable = false; // whether what comes before can be
        for ($at = 0; $at < strlen($pattern); $at += strlen($token)) {
            if (preg_match(self::TOKENS, $pattern, $match, 0, $at) !== 1) {
                return null;
            }
            $token = $match[0];

            if ($token === '\k') {
                return null;
            }
            if ($token === '[') {
                $class = self::classToPcre($pattern, $at);
                if ($class === null) {
                    return null;
                }
                [$translated, $token] = $class;
                $pcre .= $translated;
                $repeatable = true;
            } elseif ($token === '(' && preg_match('/\G\([?*]/', $pattern, $match, 0, $at) === 1) {
                return null; // something only PCRE has, such as (?i)
            } elseif ($token[0] === '(') {
                $groups[] = !str_starts_with($token, '(?<=') && !str_starts_with($token, '(?<!');
                $pcre .= $token;
                $repeatable = false;
            } elseif ($token === ')') {
                if ($groups === []) {
                    return null;
                }
                $repeatable = array_pop($groups);
                $pcre .= $token;
            } elseif (str_contains('*+?', $token[0]) || preg_match('/^\{\d/', $token) === 1) {
                if (!$repeatable) {
                    return null; // which includes a++, that PCRE gives a meaning
                }
                $pcre .= $token;
                $repeatable = false;
            } else {
                $pcre .= match ($token) {
                    '.' => '[^\n\r\x{2028}\x{2029}]',
                    '{' => '\{', // PCRE can take {,2} to be a quantifier
                    default => self::escapeToPcre($token, false),
                };
                $repeatable = !in_array($token, ['^', '$', '|', '\b', '\B'], true);
            }
        }

        return $groups === [] ? $pcre : null;
    }

    /**
     * @return array{string, string}|null the character class that starts there translated, and as it was
     */
    private static function classToPcre(string $pattern, int $start): ?array
    {
        $negated = ($pattern[$start + 1] ?? '') === '^';
        $first = $at = $start + ($negated ? 2 : 1);
        $next = function () use ($pattern, &$at): ?string {
            if (preg_match(self::CLASS_TOKENS, $pattern, $match, 0, $at) !== 1) {
                return null;
            }
            $at += strlen($match[0]);

            return $match[0];
        };

        $pcre = $negated ? '[^' : '[';
        while (($from = $next()) !== null && $from !== '\k') {
            if ($from === ']') {
                // [] is nothing and [^] is anything, where PCRE takes the ] to be in the class
                $pcre = match (true) {
                    $at > $first + 1 => $pcre . ']',
                    $negated => '[\x{0}-\x{10ffff}]',
                    default => '(?!)',
                };

                return [$pcre, substr($pattern, $start, $at - $start)];
            }
            $pcre .= self::escapeToPcre($from, true);
            if (($pattern[$at] ?? '') === '-' && ($pattern[$at + 1] ?? ']') !== ']') {
                $at++;
                $to = $next();
                if ($to === null || $to === '\k') {
                    return null;
                }
                // not a range if either side is a set of characters, as in [\w-.]: PCRE refuses that
                $isRange = array_intersect([$from, $to], ['\d', '\D', '\w', '\W', '\s', '\S']) === [];
                $pcre .= ($isRange ? '-' : '\-') . self::escapeToPcre($to, true);
            }
        }

        return null;
    }

    private static function escapeToPcre(string $token, bool $inClass): string
    {
        return match (true) {
            // only themselves in a class, where PCRE has [:alpha:], [.a.] and [=a=]
            $inClass && in_array($token, ['[', '-', ':', '.', '='], true) => '\\' . $token,
            $token[0] !== '\\' || $token === '\\' => $token,
            // \uXXXX
            $token[1] === 'u' && strlen($token) === 6 => '\x{' . substr($token, 2) . '}',
            // \xXX, \cX and \k<name>
            strlen($token) > 2 && ctype_alpha($token[1]) => $token,
            $token === '\s' => $inClass ? self::SPACES : '[' . self::SPACES . ']',
            $token === '\S' => $inClass ? self::NOT_SPACES : '[' . self::NOT_SPACES . ']',
            // only a vertical tab
            $token === '\v' => '\x0b',
            // without a letter after it, it is not an escape
            $token === '\c' => '\\\\c',
            // letters with no meaning after a backslash, some of which PCRE gives one
            ctype_alpha($token[1]) && !str_contains($inClass ? 'bdDwWnrtf' : 'bBdDwWnrtf', $token[1]) => $token[1],
            default => $token,
        };
    }
}
