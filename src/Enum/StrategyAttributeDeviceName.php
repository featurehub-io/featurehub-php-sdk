<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Enum;

enum StrategyAttributeDeviceName: string
{
    case Browser = 'browser';
    case Mobile = 'mobile';
    case Desktop = 'desktop';
    case Server = 'server';
    case Watch = 'watch';
    case Embedded = 'embedded';
}
