<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Enum;

enum RolloutStrategyFieldType: string
{
    case String = 'STRING';
    case SemanticVersion = 'SEMANTIC_VERSION';
    case Number = 'NUMBER';
    case Date = 'DATE';
    case Datetime = 'DATETIME';
    case Boolean = 'BOOLEAN';
    case IpAddress = 'IP_ADDRESS';
}
