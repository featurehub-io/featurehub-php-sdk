<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Enum;

enum StrategyAttributePlatformName: string
{
    case Linux = 'linux';
    case Windows = 'windows';
    case Macos = 'macos';
    case Android = 'android';
    case Ios = 'ios';
}
