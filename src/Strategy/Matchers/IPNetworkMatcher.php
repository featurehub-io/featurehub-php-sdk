<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

class IPNetworkMatcher implements StrategyMatcher
{
    public function match(string $suppliedValue, RolloutStrategyAttribute $attr): bool
    {
        $values = $attr->getValues() ?? [];

        return match ($attr->getConditional()) {
            RolloutStrategyAttributeConditional::Includes,
            RolloutStrategyAttributeConditional::Equals
                => $this->anyMatch($values, fn(string $x) => $this->ipInNetwork($suppliedValue, $x)),
            RolloutStrategyAttributeConditional::Excludes,
            RolloutStrategyAttributeConditional::NotEquals
                => !$this->anyMatch($values, fn(string $x) => $this->ipInNetwork($suppliedValue, $x)),
            default => false,
        };
    }

    private function ipInNetwork(string $ip, string $network): bool
    {
        if (!str_contains($network, '/')) {
            return $ip === $network;
        }

        [$subnet, $bits] = explode('/', $network, 2);
        $bits = (int) $bits;

        $ipBin = inet_pton($ip);
        $subnetBin = inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false) {
            return false;
        }

        $ipHex = bin2hex($ipBin);
        $subnetHex = bin2hex($subnetBin);

        $ipBits = '';
        $subnetBits = '';
        for ($i = 0; $i < strlen($ipHex); $i++) {
            $ipBits .= str_pad(base_convert($ipHex[$i], 16, 2), 4, '0', STR_PAD_LEFT);
            $subnetBits .= str_pad(base_convert($subnetHex[$i], 16, 2), 4, '0', STR_PAD_LEFT);
        }

        return substr($ipBits, 0, $bits) === substr($subnetBits, 0, $bits);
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
