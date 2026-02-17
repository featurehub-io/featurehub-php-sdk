<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

interface StrategyMatcher
{
    public function match(string $suppliedValue, RolloutStrategyAttribute $attr): bool;
}
