<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\FeatureContext;
use FeatureHub\Sdk\Strategy\ApplyFeature;
use PHPUnit\Framework\TestCase;

/**
 * The conformance suite every FeatureHub SDK runs. The fixture is a copy of specs/fixtures/typescript_golden.json in
 * featurehub-sdk-docs, and must stay identical to it.
 */
final class GoldenFixtureTest extends TestCase
{
    /** @var array<string, list<array<string, mixed>>> */
    private static array $fixture;

    public static function setUpBeforeClass(): void
    {
        self::$fixture = json_decode(
            (string) file_get_contents(__DIR__ . '/fixtures/typescript_golden.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public function testHashes(): void
    {
        $this->assertCount(15, self::$fixture['murmur']);
        foreach (self::$fixture['murmur'] as $case) {
            $this->assertSame($case['hash'], hexdec(hash('murmur3a', $case['key'])), "key '{$case['key']}'");
        }
    }

    public function testPercentages(): void
    {
        $this->assertCount(400, self::$fixture['percentage']);
        foreach (self::$fixture['percentage'] as $case) {
            $this->assertSame($case['value'], ApplyFeature::percentageOf($case['key'], $case['id']));
        }
    }

    public function testMatchers(): void
    {
        $this->assertCount(9493, self::$fixture['matchers']);
        $failures = [];
        foreach (self::$fixture['matchers'] as $case) {
            $attribute = [
                'fieldName' => 'ling',
                'type' => $case['type'],
                'conditional' => $case['conditional'],
                'values' => $case['values'],
            ];
            $applied = ApplyFeature::apply(
                [['id' => 'orm', 'attributes' => [$attribute]]],
                'fv',
                new FeatureContext(['ling' => $case['supplied']]),
            );
            // "throw" is an invalid regular expression or address, which must not match
            if (($applied !== null) !== ($case['result'] === true)) {
                $failures[] = json_encode($case, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        $this->assertSame([], array_slice($failures, 0, 20), count($failures) . ' cases failed');
    }

    public function testStrategies(): void
    {
        $this->assertCount(465, self::$fixture['apply']);
        foreach (self::$fixture['apply'] as $case) {
            if ($case['name'] === 'empty strategy first') {
                continue; // records a bug of the TypeScript SDK: see StrategyTest
            }
            $applied = ApplyFeature::apply(
                $case['strategies'],
                $case['featureValueId'],
                new FeatureContext($case['context']),
            );
            $message = (string) json_encode($case);
            $this->assertSame($case['matched'], $applied !== null, $message);
            $this->assertSame($case['value'], $applied?->value, $message);
            $this->assertSame($case['strategyId'], $applied?->strategyId, $message);
        }
    }
}
