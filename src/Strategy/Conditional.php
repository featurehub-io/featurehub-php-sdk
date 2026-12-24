<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * How a strategy attribute compares the context's value with its own.
 *
 * @internal
 */
enum Conditional: string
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

    /** true for the conditionals that every one of a user's values has to match, rather than any one */
    public function isExclusion(): bool
    {
        return $this === self::NotEquals || $this === self::Excludes;
    }

    /**
     * Whether a comparison (the result of <=>, supplied value first) satisfies one of the ordering conditionals.
     */
    public function ordered(int $comparison): bool
    {
        return match ($this) {
            self::Greater => $comparison > 0,
            self::GreaterEquals => $comparison >= 0,
            self::Less => $comparison < 0,
            self::LessEquals => $comparison <= 0,
            default => false,
        };
    }
}
