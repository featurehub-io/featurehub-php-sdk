<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Strategy\Conditional;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

/**
 * Numbers, and strings that are exactly a decimal number (not " 3", "1e3" or "12abc"), compared as doubles.
 *
 * @internal
 */
final class NumberMatcher implements StrategyMatcher
{
    public function convert(string|int|float|bool $supplied): ?float
    {
        if (is_bool($supplied)) {
            return null;
        }
        if (is_string($supplied) && preg_match('/^[+-]?[0-9]+(\.[0-9]+)?$/D', $supplied) !== 1) {
            return null;
        }
        $number = (float) $supplied;

        return is_finite($number) ? $number : null;
    }

    public function match(mixed $supplied, Conditional $conditional, array $values): bool
    {
        $any = false;
        foreach ($values as $value) {
            $value = $this->convert($value);
            if ($value === null) {
                continue;
            }
            $comparison = $supplied <=> $value;
            if ($comparison === 0 && $conditional === Conditional::NotEquals) {
                return false;
            }
            $any = $any
                || ($comparison === 0 && $conditional === Conditional::Equals)
                || $conditional->ordered($comparison);
        }

        return $any || $conditional === Conditional::NotEquals;
    }
}
