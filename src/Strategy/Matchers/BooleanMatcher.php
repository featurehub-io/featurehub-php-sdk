<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Strategy\Conditional;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

/**
 * A boolean, or "true" or "false" in any case. Only the first of the attribute's values counts.
 *
 * @internal
 */
final class BooleanMatcher implements StrategyMatcher
{
    public function convert(string|int|float|bool $supplied): ?bool
    {
        return match (is_string($supplied) ? strtolower($supplied) : $supplied) {
            true, 'true' => true,
            false, 'false' => false,
            default => null,
        };
    }

    public function match(mixed $supplied, Conditional $conditional, array $values): bool
    {
        foreach ($values as $value) {
            $value = $this->convert($value);
            if ($value !== null) {
                return match ($conditional) {
                    Conditional::Equals => $supplied === $value,
                    Conditional::NotEquals => $supplied !== $value,
                    default => false,
                };
            }
        }

        return false;
    }
}
