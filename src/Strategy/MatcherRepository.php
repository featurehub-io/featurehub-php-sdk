<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

interface MatcherRepository
{
    public function findMatcher(RolloutStrategyAttribute $attr): StrategyMatcher;
}
