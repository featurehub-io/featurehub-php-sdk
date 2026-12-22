<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Strategy\Conditional;
use FeatureHub\Sdk\Strategy\Ipv4Block;
use FeatureHub\Sdk\Strategy\JsValue;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

/**
 * Whether an IPv4 address or block is within any of the values' blocks. IPv6 is not supported.
 *
 * @internal
 */
final class IpAddressMatcher implements StrategyMatcher
{
    public function convert(string|int|float|bool $supplied): ?Ipv4Block
    {
        return Ipv4Block::tryParse(JsValue::toString($supplied));
    }

    public function match(mixed $supplied, Conditional $conditional, array $values): bool
    {
        assert($supplied instanceof Ipv4Block);
        $exclusion = $conditional->isExclusion();
        if (!$exclusion && $conditional !== Conditional::Equals && $conditional !== Conditional::Includes) {
            return false;
        }

        $within = false;
        foreach ($values as $value) {
            $block = $this->convert($value);
            if ($block === null) {
                if ($exclusion) {
                    return false; // what was meant to be excluded is not known
                }
                continue;
            }
            $within = $within || $block->contains($supplied);
        }

        return $within !== $exclusion;
    }
}
