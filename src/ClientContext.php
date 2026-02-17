<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use FeatureHub\Sdk\Enum\StrategyAttributeCountryName;
use FeatureHub\Sdk\Enum\StrategyAttributeDeviceName;
use FeatureHub\Sdk\Enum\StrategyAttributePlatformName;

abstract class ClientContext
{
    public const USER_KEY = 'userkey';
    public const SESSION = 'session';
    public const COUNTRY = 'country';
    public const DEVICE = 'device';
    public const PLATFORM = 'platform';
    public const VERSION = 'version';

    protected array $attributes = [];
    protected InternalFeatureRepository $repository;

    public function __construct(InternalFeatureRepository $repo)
    {
        $this->repository = $repo;
    }

    public function userKey(string $value): static
    {
        $this->attributes[self::USER_KEY] = [$value];
        return $this;
    }

    public function sessionKey(string $value): static
    {
        $this->attributes[self::SESSION] = [$value];
        return $this;
    }

    public function country(StrategyAttributeCountryName $value): static
    {
        $this->attributes[self::COUNTRY] = [$value];
        return $this;
    }

    public function device(StrategyAttributeDeviceName $value): static
    {
        $this->attributes[self::DEVICE] = [$value];
        return $this;
    }

    public function platform(StrategyAttributePlatformName $value): static
    {
        $this->attributes[self::PLATFORM] = [$value];
        return $this;
    }

    public function version(string $version): static
    {
        $this->attributes[self::VERSION] = [$version];
        return $this;
    }

    /** @param string[] $values */
    public function attributeValues(string $key, array $values): static
    {
        $this->attributes[$key] = $values;
        return $this;
    }

    public function clear(): static
    {
        $this->attributes = [];
        return $this;
    }

    public function getAttr(string $key, ?string $defaultValue = null): mixed
    {
        if (isset($this->attributes[$key])) {
            return $this->attributes[$key][0];
        }
        return $defaultValue;
    }

    public function getDefaultPercentageKey(): ?string
    {
        $val = $this->getAttr(self::SESSION) ?: $this->getAttr(self::USER_KEY);
        return $val !== null ? (string) $val : null;
    }

    public function isEnabled(string $name): bool
    {
        return $this->feature($name)->isEnabled();
    }

    public function feature(string $name): FeatureState
    {
        return $this->repository->feature($name);
    }

    public function isSet(string $name): bool
    {
        return $this->feature($name)->isValueSet();
    }

    public function getNumber(string $name): int|float|null
    {
        return $this->feature($name)->getNumber();
    }

    public function getString(string $name): ?string
    {
        return $this->feature($name)->getString();
    }

    public function getJson(string $name): mixed
    {
        $val = $this->feature($name)->getRawJson();
        return $val !== null ? json_decode($val, true) : null;
    }

    public function getRawJson(string $name): ?string
    {
        return $this->feature($name)->getRawJson();
    }

    public function getFlag(string $name): ?bool
    {
        return $this->feature($name)->getFlag();
    }

    public function getBoolean(string $name): ?bool
    {
        return $this->feature($name)->getBoolean();
    }

    public function exists(string $name): bool
    {
        return $this->feature($name)->exists();
    }

    abstract public function build(): static;

    public function buildSync(): static
    {
        return $this->build();
    }
}
