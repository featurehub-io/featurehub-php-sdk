<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

class StringMatcher implements StrategyMatcher
{
    public function match(string $suppliedValue, RolloutStrategyAttribute $attr): bool
    {
        $vals = $attr->getStrValues();

        return match ($attr->getConditional()) {
            RolloutStrategyAttributeConditional::Equals
                => $this->anyMatch($vals, fn(string $x) => $suppliedValue === $x),
            RolloutStrategyAttributeConditional::NotEquals
                => !$this->anyMatch($vals, fn(string $x) => $suppliedValue === $x),
            RolloutStrategyAttributeConditional::EndsWith
                => $this->anyMatch($vals, fn(string $x) => str_ends_with($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::StartsWith
                => $this->anyMatch($vals, fn(string $x) => str_starts_with($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::Greater
                => $this->anyMatch($vals, fn(string $x) => $suppliedValue > $x),
            RolloutStrategyAttributeConditional::GreaterEquals
                => $this->anyMatch($vals, fn(string $x) => $suppliedValue >= $x),
            RolloutStrategyAttributeConditional::Less
                => $this->anyMatch($vals, fn(string $x) => $suppliedValue < $x),
            RolloutStrategyAttributeConditional::LessEquals
                => $this->anyMatch($vals, fn(string $x) => $suppliedValue <= $x),
            RolloutStrategyAttributeConditional::Includes
                => $this->anyMatch($vals, fn(string $x) => str_contains($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::Excludes
                => !$this->anyMatch($vals, fn(string $x) => str_contains($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::Regex
                => $this->anyMatch($vals, fn(string $x) => (bool) preg_match('/' . $x . '/', $suppliedValue)),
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
