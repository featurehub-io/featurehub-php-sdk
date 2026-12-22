<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

/**
 * One feature, as FeatureHub Edge delivers it and stores keep it.
 */
final class FeatureState
{
    public const BOOLEAN = 'BOOLEAN';
    public const STRING = 'STRING';
    public const NUMBER = 'NUMBER';
    public const JSON = 'JSON';

    /**
     * @param mixed $value null if the feature has no value; a JSON feature's is a string of JSON text
     * @param string|null $strategyId the strategy that supplied the value, if whatever wrote it applied one
     * @param array<array-key, string> $properties
     * @param list<array<string, mixed>> $strategies
     */
    private function __construct(
        public readonly string $id,
        public readonly string $key,
        public readonly int $version,
        public readonly string $type,
        public readonly mixed $value,
        public readonly bool $locked,
        public readonly ?string $strategyId,
        public readonly array $properties,
        public readonly array $strategies,
    ) {
    }

    /**
     * Null if it is not a valid feature: without an id, key, version or known type.
     */
    public static function fromJson(mixed $json): ?self
    {
        if (!is_array($json)) {
            return null;
        }
        $id = $json['id'] ?? null;
        $key = $json['key'] ?? null;
        $version = $json['version'] ?? null;
        $type = $json['type'] ?? null;
        if (
            !is_string($id) || !is_string($key) || !(is_int($version) || is_float($version))
            || !in_array($type, [self::BOOLEAN, self::STRING, self::NUMBER, self::JSON], true)
        ) {
            return null;
        }
        $strategyId = $json['v'] ?? null;

        return new self(
            $id,
            $key,
            (int) $version,
            $type,
            $json['value'] ?? null,
            ($json['l'] ?? null) === true,
            is_string($strategyId) ? $strategyId : null,
            is_array($json['fp'] ?? null) ? array_filter($json['fp'], is_string(...)) : [],
            is_array($json['strategies'] ?? null) ? array_values(array_filter($json['strategies'], is_array(...))) : [],
        );
    }
}
