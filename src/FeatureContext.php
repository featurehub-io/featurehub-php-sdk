<?php

declare(strict_types=1);

namespace FeatureHub\Sdk;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use FeatureHub\Sdk\Strategy\JsValue;
use OpenFeature\interfaces\flags\EvaluationContext;

/**
 * The attributes strategies are matched against, taken from an OpenFeature evaluation context.
 */
final class FeatureContext
{
    /** recognised in any case, and always known to strategies in lowercase */
    private const WELL_KNOWN = ['device', 'country', 'platform', 'session', 'version'];

    /**
     * @param array<array-key, string|int|float|bool|list<string|int|float|bool>> $attributes
     */
    public function __construct(private readonly array $attributes = [])
    {
    }

    /**
     * @throws InvalidContextException if an attribute is anything but a string, number, boolean, date-time or a list
     *     of those
     */
    public static function fromEvaluationContext(?EvaluationContext $context): self
    {
        if ($context === null) {
            return new self();
        }

        $attributes = [];
        foreach ($context->getAttributes()->toArray() as $name => $value) {
            if ($value === null) {
                continue;
            }
            $value = is_array($value) ? self::list((string) $name, $value) : self::scalar((string) $name, $value);
            $lower = strtolower((string) $name);
            if ($lower === 'targetingkey' || $lower === 'userkey') {
                $attributes['userkey'] = is_array($value)
                    ? array_map(JsValue::toString(...), $value)
                    : JsValue::toString($value);
            } else {
                $attributes[in_array($lower, self::WELL_KNOWN, true) ? $lower : $name] = $value;
            }
        }

        $targetingKey = $context->getTargetingKey();
        if ($targetingKey !== null && $targetingKey !== '') {
            $attributes['userkey'] = $targetingKey;
        }

        return new self($attributes);
    }

    /**
     * @return string|int|float|bool|list<string|int|float|bool>|null
     */
    public function get(string $name): string|int|float|bool|array|null
    {
        return $this->attributes[$name] ?? null;
    }

    /**
     * What a percentage rollout is keyed by when it names no attributes: the session, or else the user.
     */
    public function defaultPercentageKey(): ?string
    {
        $key = $this->get('session') ?? $this->get('userkey');

        return $key === null ? null : JsValue::join($key);
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string|int|float|bool>
     */
    private static function list(string $name, array $values): array
    {
        if (!array_is_list($values)) {
            throw new InvalidContextException("the context attribute '$name' is an object");
        }

        return array_map(
            fn (mixed $value) => self::scalar($name, $value),
            array_values(array_filter($values, fn (mixed $value) => $value !== null)),
        );
    }

    private static function scalar(string $name, mixed $value): string|int|float|bool
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z');
        }
        if (!is_scalar($value)) {
            throw new InvalidContextException(
                "the context attribute '$name' has a value that is not a string, number, boolean or date-time",
            );
        }

        return $value;
    }
}
