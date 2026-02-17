<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

class BooleanMatcher implements StrategyMatcher
{
    public function match(string $suppliedValue, RolloutStrategyAttribute $attr): bool
    {
        $val = strtolower($suppliedValue) === 'true';

        $attrVal = $attr->getValues()[0];
        // Handle PHP booleans: (string)false = '', (string)true = '1'
        if (is_bool($attrVal)) {
            $attrBool = $attrVal;
        } else {
            $attrBool = strtolower((string) $attrVal) === 'true';
        }

        return match ($attr->getConditional()) {
            RolloutStrategyAttributeConditional::Equals => $val === $attrBool,
            RolloutStrategyAttributeConditional::NotEquals => $val !== $attrBool,
            default => false,
        };
    }
}
