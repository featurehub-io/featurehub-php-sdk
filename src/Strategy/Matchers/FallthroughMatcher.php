<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

class FallthroughMatcher implements StrategyMatcher
{
    public function match(string $suppliedValue, RolloutStrategyAttribute $attr): bool
    {
        return false;
    }
}
