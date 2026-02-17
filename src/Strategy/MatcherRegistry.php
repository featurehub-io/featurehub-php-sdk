<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

use FeatureHub\Sdk\Enum\RolloutStrategyFieldType;
use FeatureHub\Sdk\Strategy\Matchers\BooleanMatcher;
use FeatureHub\Sdk\Strategy\Matchers\FallthroughMatcher;
use FeatureHub\Sdk\Strategy\Matchers\IPNetworkMatcher;
use FeatureHub\Sdk\Strategy\Matchers\NumberMatcher;
use FeatureHub\Sdk\Strategy\Matchers\SemanticVersionMatcher;
use FeatureHub\Sdk\Strategy\Matchers\StringMatcher;

class MatcherRegistry implements MatcherRepository
{
    public function findMatcher(RolloutStrategyAttribute $attr): StrategyMatcher
    {
        return match ($attr->getFieldType()) {
            RolloutStrategyFieldType::String,
            RolloutStrategyFieldType::Date,
            RolloutStrategyFieldType::Datetime => new StringMatcher(),
            RolloutStrategyFieldType::SemanticVersion => new SemanticVersionMatcher(),
            RolloutStrategyFieldType::Number => new NumberMatcher(),
            RolloutStrategyFieldType::Boolean => new BooleanMatcher(),
            RolloutStrategyFieldType::IpAddress => new IPNetworkMatcher(),
        };
    }
}
