<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * Every FeatureHub SDK writes values as strings the way JavaScript does, so that a user is always in the same
 * percentage bucket and matches the same strategies.
 *
 * @internal
 */
final class JsValue
{
    public static function toString(string|int|float|bool $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_nan($value)) {
            return 'NaN';
        }
        if (is_infinite($value)) {
            return $value > 0 ? 'Infinity' : '-Infinity';
        }
        if ($value === 0.0) {
            return '0'; // and not -0
        }

        return self::floatToString($value);
    }

    /**
     * Strings of the elements of a list, or of a single value, joined by commas.
     *
     * @param string|int|float|bool|list<string|int|float|bool> $value
     */
    public static function join(string|int|float|bool|array $value): string
    {
        return is_array($value) ? implode(',', array_map(self::toString(...), $value)) : self::toString($value);
    }

    /**
     * @param string|int|float|bool|list<string|int|float|bool>|null $value
     */
    public static function isTruthy(string|int|float|bool|array|null $value): bool
    {
        return match (true) {
            is_string($value) => $value !== '', // "0" is true in JavaScript
            is_array($value) => true, // as is an empty list
            is_float($value) => $value !== 0.0 && !is_nan($value),
            default => (bool) $value,
        };
    }

    /**
     * ECMAScript's Number::toString: the fewest digits that read back as the same number, with an exponent only from
     * 1e21 up and below 1e-6.
     */
    private static function floatToString(float $value): string
    {
        // a precision of -1 gives the fewest digits, whatever the ini settings
        preg_match('/^(-?)(\d+)(?:\.(\d+))?(?:E([+-]\d+))?$/D', sprintf('%.*H', -1, $value), $m);
        $sign = $m[1] ?? '';
        $whole = $m[2] ?? '';
        $all = $whole . ($m[3] ?? '');
        $digits = ltrim($all, '0');
        // the number is 0.<digits> * 10^point
        $point = strlen($whole) + (int) ($m[4] ?? 0) - (strlen($all) - strlen($digits));
        $digits = rtrim($digits, '0');
        $count = strlen($digits);

        if ($point > 21 || $point <= -6) {
            $fraction = $count > 1 ? '.' . substr($digits, 1) : '';

            return $sign . $digits[0] . $fraction . 'e' . ($point > 0 ? '+' : '-') . abs($point - 1);
        }
        if ($point <= 0) {
            return $sign . '0.' . str_repeat('0', -$point) . $digits;
        }
        if ($count <= $point) {
            return $sign . str_pad($digits, $point, '0');
        }

        return $sign . substr($digits, 0, $point) . '.' . substr($digits, $point);
    }
}
