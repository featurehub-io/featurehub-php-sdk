<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Enum;

enum RolloutStrategyAttributeConditional: string
{
    case Equals = 'EQUALS';
    case EndsWith = 'ENDS_WITH';
    case StartsWith = 'STARTS_WITH';
    case Greater = 'GREATER';
    case GreaterEquals = 'GREATER_EQUALS';
    case Less = 'LESS';
    case LessEquals = 'LESS_EQUALS';
    case NotEquals = 'NOT_EQUALS';
    case Includes = 'INCLUDES';
    case Excludes = 'EXCLUDES';
    case Regex = 'REGEX';
}
