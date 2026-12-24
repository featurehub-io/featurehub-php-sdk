<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * The strategy that matched a context.
 *
 * @internal
 */
final class Applied
{
    public function __construct(
        public readonly ?string $strategyId,
        public readonly mixed $value,
        /** whether it was a percentage rollout */
        public readonly bool $split,
    ) {
    }
}
