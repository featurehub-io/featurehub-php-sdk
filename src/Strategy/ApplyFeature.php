<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

use FeatureHub\Sdk\ClientContext;
use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Enum\RolloutStrategyFieldType;

class ApplyFeature
{
    private PercentageCalculator $percentageCalculator;
    private MatcherRepository $matcherRepository;

    public function __construct(
        ?PercentageCalculator $percentageCalculator = null,
        ?MatcherRepository $matcherRepository = null
    ) {
        $this->percentageCalculator = $percentageCalculator ?? new Murmur3PercentageCalculator();
        $this->matcherRepository = $matcherRepository ?? new MatcherRegistry();
    }

    /**
     * @param RolloutStrategy[]|null $strategies
     */
    public function apply(?array $strategies, string $key, string $featureValueId, ?ClientContext $context): Applied
    {
        if ($context === null || $strategies === null || count($strategies) === 0) {
            return new Applied(false, null);
        }

        $percentage = null;
        $percentageKey = null;
        $basePercentage = [];
        $defaultPercentageKey = $context->getDefaultPercentageKey();

        foreach ($strategies as $rsi) {
            if ($rsi->getPercentage() !== 0 && ($defaultPercentageKey !== null || $rsi->hasPercentageAttributes())) {
                $newPercentageKey = self::determinePercentageKey($context, $rsi);

                if (!isset($basePercentage[$newPercentageKey])) {
                    $basePercentage[$newPercentageKey] = 0.0;
                }

                $basePercentageVal = $basePercentage[$newPercentageKey];

                if ($percentage === null || $newPercentageKey !== $percentageKey) {
                    $percentageKey = $newPercentageKey;
                    $percentage = $this->percentageCalculator->determineClientPercentage(
                        $percentageKey,
                        $featureValueId
                    );

                    $useBasePercentage = $rsi->hasAttributes() ? 0 : $basePercentageVal;

                    if ($percentage <= ($useBasePercentage + $rsi->getPercentage())) {
                        if (!$rsi->hasAttributes() || ($rsi->hasAttributes() && $this->matchAttribute($context, $rsi))) {
                            return new Applied(true, $rsi->getValue());
                        }
                    }

                    if (!$rsi->hasAttributes()) {
                        $basePercentage[$percentageKey] = $basePercentage[$percentageKey] + $rsi->getPercentage();
                    }
                }
            }

            if ($rsi->getPercentage() === 0 && $rsi->hasAttributes() && $this->matchAttribute($context, $rsi)) {
                return new Applied(true, $rsi->getValue());
            }
        }

        return new Applied(false, null);
    }

    public function matchAttribute(ClientContext $context, RolloutStrategy $rs): bool
    {
        foreach ($rs->getAttributes() as $attr) {
            $suppliedValue = $context->getAttr($attr->getFieldName());

            if ($suppliedValue === null && strtolower($attr->getFieldName()) === 'now') {
                if ($attr->getFieldType() === RolloutStrategyFieldType::Date) {
                    $suppliedValue = gmdate('Y-m-d');
                } elseif ($attr->getFieldType() === RolloutStrategyFieldType::Datetime) {
                    $suppliedValue = gmdate('Y-m-d\TH:i:s\Z');
                }
            }

            if ($attr->getValues() === null && $suppliedValue === null) {
                if ($attr->getConditional() !== RolloutStrategyAttributeConditional::Equals) {
                    return false;
                }
                continue;
            }

            if ($attr->getValues() === null || $suppliedValue === null) {
                return false;
            }

            if (!$this->matcherRepository->findMatcher($attr)->match($suppliedValue, $attr)) {
                return false;
            }
        }

        return true;
    }

    public static function determinePercentageKey(ClientContext $context, RolloutStrategy $rs): string
    {
        if (!$rs->hasPercentageAttributes()) {
            return $context->getDefaultPercentageKey();
        }

        return implode('$', array_map(
            fn(string $x) => (string) ($context->getAttr($x, '<none>') ?? '<none>'),
            $rs->getPercentageAttributes()
        ));
    }
}
