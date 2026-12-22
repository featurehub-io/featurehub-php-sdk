<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

use FeatureHub\Sdk\FeatureContext;
use FeatureHub\Sdk\Strategy\Matchers\BooleanMatcher;
use FeatureHub\Sdk\Strategy\Matchers\DateMatcher;
use FeatureHub\Sdk\Strategy\Matchers\IpAddressMatcher;
use FeatureHub\Sdk\Strategy\Matchers\NumberMatcher;
use FeatureHub\Sdk\Strategy\Matchers\SemanticVersionMatcher;
use FeatureHub\Sdk\Strategy\Matchers\StringMatcher;

/**
 * Finds the rollout strategy that applies to a context (rollout-strategies.yaml 2.1.0 in featurehub-sdk-docs).
 *
 * @internal
 */
final class ApplyFeature
{
    /** percentages are out of this, so 250000 is 25% */
    private const MAX_PERCENTAGE = 1_000_000;

    /**
     * @param list<array<string, mixed>> $strategies
     */
    public static function apply(array $strategies, string $featureId, FeatureContext $context): ?Applied
    {
        $percentage = null;
        $percentageKey = null;
        $used = []; // how much of the percentage earlier strategies have taken, for each percentage key
        $defaultKey = $context->defaultPercentageKey();

        foreach ($strategies as $strategy) {
            $share = is_numeric($strategy['percentage'] ?? null) ? (int) $strategy['percentage'] : 0;
            $attributes = self::list($strategy['attributes'] ?? null);
            $keyedBy = self::list($strategy['percentageAttributes'] ?? null);

            if ($share !== 0) {
                if (!JsValue::isTruthy($defaultKey) && $keyedBy === []) {
                    continue;
                }
                $key = $keyedBy === [] ? (string) $defaultKey : self::percentageKey($context, $keyedBy);
                $used[$key] ??= 0;
                if ($percentage === null || $key !== $percentageKey) {
                    $percentageKey = $key;
                    $percentage = self::percentageOf($key, $featureId);
                }
                // a percentage of the users who match some attributes stands alone, others stack up
                $from = $attributes === [] ? $used[$key] : 0;
                if ($percentage <= $from + $share && self::attributesMatch($context, $attributes)) {
                    return self::applied($strategy, true);
                }
                if ($attributes === []) {
                    $used[$key] += $share;
                }
            } elseif ($attributes !== [] && self::attributesMatch($context, $attributes)) {
                return self::applied($strategy, false);
            }
        }

        return null;
    }

    public static function percentageOf(string $key, string $featureId): int
    {
        return (int) floor(hexdec(hash('murmur3a', $key . $featureId)) / 2 ** 32 * self::MAX_PERCENTAGE);
    }

    public static function matcher(mixed $type): ?StrategyMatcher
    {
        return match ($type) {
            'STRING' => new StringMatcher(),
            'NUMBER' => new NumberMatcher(),
            'BOOLEAN' => new BooleanMatcher(),
            'SEMANTIC_VERSION' => new SemanticVersionMatcher(),
            'IP_ADDRESS' => new IpAddressMatcher(),
            'DATE' => new DateMatcher(false),
            'DATETIME' => new DateMatcher(true),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $strategy
     */
    private static function applied(array $strategy, bool $split): Applied
    {
        $id = $strategy['id'] ?? null;

        return new Applied(is_string($id) ? $id : null, $strategy['value'] ?? null, $split);
    }

    /**
     * @param list<mixed> $names
     */
    private static function percentageKey(FeatureContext $context, array $names): string
    {
        return implode('$', array_map(function (mixed $name) use ($context) {
            $value = is_string($name) ? $context->get($name) : null;

            return $value !== null && JsValue::isTruthy($value) ? JsValue::join($value) : '<none>';
        }, $names));
    }

    /**
     * @param list<mixed> $attributes
     */
    private static function attributesMatch(FeatureContext $context, array $attributes): bool
    {
        foreach ($attributes as $attribute) {
            if (!is_array($attribute) || !self::attributeMatches($context, $attribute)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<mixed> $attribute
     */
    private static function attributeMatches(FeatureContext $context, array $attribute): bool
    {
        $name = $attribute['fieldName'] ?? null;
        $type = $attribute['type'] ?? null;
        $conditional = is_string($attribute['conditional'] ?? null)
            ? Conditional::tryFrom($attribute['conditional'])
            : null;
        $matcher = self::matcher($type);
        if (!is_string($name) || $conditional === null || $matcher === null) {
            return false;
        }

        $supplied = $context->get($name);
        if ($supplied === null || ($supplied === [] && strtolower($name) === 'now')) {
            $supplied = match ($type) {
                'DATE' => gmdate('Y-m-d'),
                'DATETIME' => gmdate('Y-m-d\TH:i:s\Z'),
                default => null,
            };
        }

        $values = array_values(array_filter(self::list($attribute['values'] ?? null), is_scalar(...)));
        $matched = false;
        foreach (is_array($supplied) ? $supplied : [$supplied] as $element) {
            $element = $element === null ? null : $matcher->convert($element);
            if ($element === null) {
                continue; // not of the attribute's type: as if it had not been supplied
            }
            $matched = $matcher->match($element, $conditional, $values);
            // an exclusion needs every element to match, the others any one
            if ($matched !== $conditional->isExclusion()) {
                return $matched;
            }
        }

        return $matched;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
