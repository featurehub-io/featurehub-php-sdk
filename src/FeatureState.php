<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

interface FeatureState
{
    public function getValue(): mixed;

    public function isLocked(): bool;

    public function getId(): ?string;

    public function getVersion(): int;

    public function getKey(): string;

    public function getString(): ?string;

    public function getNumber(): int|float|null;

    public function getRawJson(): ?string;

    public function getBoolean(): ?bool;

    public function getFlag(): ?bool;

    public function isEnabled(): bool;

    public function isValueSet(): bool;

    public function exists(): bool;

    public function withContext(ClientContext $ctx): FeatureState;
}
