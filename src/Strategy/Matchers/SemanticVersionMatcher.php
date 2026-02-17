<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use Composer\Semver\Comparator;
use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

class SemanticVersionMatcher implements StrategyMatcher
{
    public function match(string $suppliedValue, RolloutStrategyAttribute $attr): bool
    {
        $vals = $attr->getStrValues();

        return match ($attr->getConditional()) {
            RolloutStrategyAttributeConditional::Includes,
            RolloutStrategyAttributeConditional::Equals
                => $this->anyMatch($vals, fn(string $x) => Comparator::equalTo($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::Excludes,
            RolloutStrategyAttributeConditional::NotEquals
                => !$this->anyMatch($vals, fn(string $x) => Comparator::equalTo($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::Greater
                => $this->anyMatch($vals, fn(string $x) => Comparator::greaterThan($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::GreaterEquals
                => $this->anyMatch($vals, fn(string $x) => Comparator::greaterThanOrEqualTo($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::Less
                => $this->anyMatch($vals, fn(string $x) => Comparator::lessThan($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::LessEquals
                => $this->anyMatch($vals, fn(string $x) => Comparator::lessThanOrEqualTo($suppliedValue, $x)),
            default => false,
        };
    }

    /** @param string[] $vals */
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
