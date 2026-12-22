<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use FeatureHub\Sdk\Strategy\Conditional;
use FeatureHub\Sdk\Strategy\JsValue;
use FeatureHub\Sdk\Strategy\SemVer;
use FeatureHub\Sdk\Strategy\SemVerRange;
use FeatureHub\Sdk\Strategy\StrategyMatcher;

/**
 * Versions, compared by SemVer precedence; the values of INCLUDES and EXCLUDES are node-semver ranges.
 *
 * @internal
 */
final class SemanticVersionMatcher implements StrategyMatcher
{
    public function convert(string|int|float|bool $supplied): ?SemVer
    {
        return SemVer::tryParse(JsValue::toString($supplied));
    }

    public function match(mixed $supplied, Conditional $conditional, array $values): bool
    {
        assert($supplied instanceof SemVer);
        $satisfies = match ($conditional) {
            Conditional::Includes, Conditional::Excludes =>
                fn (string $value) => SemVerRange::tryParse($value)?->test($supplied),
            Conditional::Equals, Conditional::NotEquals =>
                fn (string $value) => SemVer::tryParse($value)?->compareTo($supplied) === 0,
            Conditional::StartsWith, Conditional::EndsWith, Conditional::Regex => null,
            default => function (string $value) use ($supplied, $conditional) {
                $version = SemVer::tryParse($value);

                return $version !== null && $conditional->ordered($supplied->compareTo($version));
            },
        };
        if ($satisfies === null) {
            return false;
        }

        foreach ($values as $value) {
            if ($satisfies(JsValue::toString($value)) === true) {
                return !$conditional->isExclusion();
            }
        }

        return $conditional->isExclusion();
    }
}
