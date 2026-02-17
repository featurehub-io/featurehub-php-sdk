<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

interface PercentageCalculator
{
    public function determineClientPercentage(string $percentageText, string $featureId): float;
}
