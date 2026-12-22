<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * Matches one of the values a context supplies against a strategy attribute of one type.
 *
 * @internal
 */
interface StrategyMatcher
{
    /**
     * The supplied value as this type, or null if it is not one.
     */
    public function convert(string|int|float|bool $supplied): mixed;

    /**
     * @param mixed $supplied what convert returned
     * @param list<string|int|float|bool> $values the attribute's values
     */
    public function match(mixed $supplied, Conditional $conditional, array $values): bool;
}
