<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

class NumberMatcher implements StrategyMatcher
{
    public function match(string $suppliedValue, RolloutStrategyAttribute $attr): bool
    {
        if (!is_numeric($suppliedValue)) {
            return false;
        }

        $parsedVal = (float) $suppliedValue;

        // these we treat as strings
        if (in_array($attr->getConditional(), [
            RolloutStrategyAttributeConditional::EndsWith,
            RolloutStrategyAttributeConditional::StartsWith,
            RolloutStrategyAttributeConditional::Regex,
        ])) {
            $strVals = $attr->getStrValues();
            return match ($attr->getConditional()) {
                RolloutStrategyAttributeConditional::EndsWith
                    => $this->anyMatch($strVals, fn(string $x) => str_ends_with($suppliedValue, $x)),
                RolloutStrategyAttributeConditional::StartsWith
                    => $this->anyMatch($strVals, fn(string $x) => str_starts_with($suppliedValue, $x)),
                RolloutStrategyAttributeConditional::Regex
                    => $this->anyMatch($strVals, fn(string $x) => (bool) preg_match('/' . $x . '/', $suppliedValue)),
                default => false,
            };
        }

        // the rest we treat as floats
        $vals = $attr->getFloatValues();

        return match ($attr->getConditional()) {
            RolloutStrategyAttributeConditional::Equals,
            RolloutStrategyAttributeConditional::Includes
                => $this->anyMatch($vals, fn(float $x) => $parsedVal == $x),
            RolloutStrategyAttributeConditional::NotEquals,
            RolloutStrategyAttributeConditional::Excludes
                => !$this->anyMatch($vals, fn(float $x) => $parsedVal == $x),
            RolloutStrategyAttributeConditional::Greater
                => $this->anyMatch($vals, fn(float $x) => $parsedVal > $x),
            RolloutStrategyAttributeConditional::GreaterEquals
                => $this->anyMatch($vals, fn(float $x) => $parsedVal >= $x),
            RolloutStrategyAttributeConditional::Less
                => $this->anyMatch($vals, fn(float $x) => $parsedVal < $x),
            RolloutStrategyAttributeConditional::LessEquals
                => $this->anyMatch($vals, fn(float $x) => $parsedVal <= $x),
            default => false,
        };
    }

    private function anyMatch(array $vals, callable $predicate): bool
    {
        foreach ($vals as $v) {
            if ($predicate($v)) {
                return true;
            }
        }
        return false;
    }
}
