<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use InvalidArgumentException;

/**
 * An OpenFeature evaluation context holds something FeatureHub cannot match a strategy against.
 */
final class InvalidContextException extends InvalidArgumentException
{
}
