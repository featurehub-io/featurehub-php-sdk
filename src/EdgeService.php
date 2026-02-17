<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

interface EdgeService
{
    public function poll(): void;

    public function clientEvaluated(): bool;

    public function close(): void;

    public function contextChange(string $header): void;
}
