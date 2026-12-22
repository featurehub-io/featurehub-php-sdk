<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy\Matchers;

use DateTimeImmutable;
use DateTimeZone;
use FeatureHub\Sdk\Strategy\JsValue;

/**
 * ISO-8601 dates and date-times, compared as strings: their date, or their date and time to the second, in UTC. A
 * date-time without an offset is UTC.
 *
 * @internal
 */
final class DateMatcher extends StringMatcher
{
    private const PATTERN =
        '/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?(Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)?)?$/D';

    public function __construct(private readonly bool $withTime)
    {
    }

    public function convert(string|int|float|bool $supplied): ?string
    {
        if (
            !is_string($supplied)
            || preg_match(self::PATTERN, strtoupper(trim($supplied)), $m, PREG_UNMATCHED_AS_NULL) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59
        ) {
            return null;
        }

        return (new DateTimeImmutable(
            sprintf('%s-%s-%sT%02d:%02d:%02d%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6], $m[7] ?? 'Z'),
        ))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format($this->withTime ? 'Y-m-d\TH:i:s\Z' : 'Y-m-d');
    }

    protected function value(string|int|float|bool $value): string
    {
        // the values of a DATE are always dates already
        return ($this->withTime ? $this->convert($value) : null) ?? JsValue::toString($value);
    }
}
