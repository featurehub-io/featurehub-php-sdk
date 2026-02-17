<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Tests;

use FeatureHub\Sdk\Enum\RolloutStrategyAttributeConditional;
use FeatureHub\Sdk\Enum\RolloutStrategyFieldType;
use FeatureHub\Sdk\Strategy\MatcherRegistry;
use FeatureHub\Sdk\Strategy\RolloutStrategyAttribute;
use PHPUnit\Framework\TestCase;

class StrategyMatcherTest extends TestCase
{
    private MatcherRegistry $matcher;
    private RolloutStrategyFieldType $fieldType;

    protected function setUp(): void
    {
        $this->matcher = new MatcherRegistry();
    }

    private function assertMatchEquals(
        RolloutStrategyAttributeConditional $condition,
        array $vals,
        ?string $suppliedVal,
        bool $matches
    ): void {
        $rsa = new RolloutStrategyAttribute([
            'conditional' => $condition->value,
            'type' => $this->fieldType->value,
            'values' => $vals,
        ]);

        $this->assertSame(
            $matches,
            $this->matcher->findMatcher($rsa)->match($suppliedVal ?? '', $rsa)
        );
    }

    public function testBooleanStrategyMatcher(): void
    {
        $this->fieldType = RolloutStrategyFieldType::Boolean;

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['true'], 'true', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['true'], 'true', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['true'], 'false', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [true], 'true', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['true'], 'false', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [true], 'false', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [false], 'false', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [false], 'true', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['false'], 'true', false);
    }

    public function testStringStrategyMatcher(): void
    {
        $this->fieldType = RolloutStrategyFieldType::String;

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['a', 'b'], 'a', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Includes, ['a', 'b'], 'a', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['a', 'b'], 'a', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['a', 'b'], 'a', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['a', 'b'], 'c', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, ['a', 'b'], 'a', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, ['a', 'b'], 'a', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, ['a', 'b'], 'c', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['a', 'b'], 'a', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['a', 'b'], '1', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['a', 'b'], 'b', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['a', 'b'], 'c', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['a', 'b'], 'a', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['a', 'b'], 'b', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['a', 'b'], '1', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['a', 'b'], 'c', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::StartsWith, ['fr'], 'fred', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::StartsWith, ['fr'], 'mar', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::EndsWith, ['ed'], 'fred', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::EndsWith, ['fred'], 'mar', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['(.*)gold(.*)'], 'actapus (gold)', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['(.*)gold(.*)'], '(.*)purple(.*)', false);
    }

    public function testSemanticVersions(): void
    {
        $this->fieldType = RolloutStrategyFieldType::SemanticVersion;

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['2.0.3'], '2.0.3', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['2.0.3', '2.0.1'], '2.0.3', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['2.0.3'], '2.0.1', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['2.0.3'], '2.0.1', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['2.0.3'], '2.0.3', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, ['2.0.0'], '2.1.0', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, ['2.0.0'], '2.0.1', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, ['2.0.0'], '1.2.1', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, ['7.1.0'], '7.1.6', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, ['7.1.6'], '7.1.6', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, ['7.1.6'], '7.1.2', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2.0.0'], '1.1.0', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2.0.0'], '1.0.1', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2.0.0'], '1.9.9', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2.0.0'], '3.2.1', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['7.1.0'], '7.0.6', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['7.1.6'], '7.1.2', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['7.1.2'], '7.1.6', false);
    }

    public function testIps(): void
    {
        $this->fieldType = RolloutStrategyFieldType::IpAddress;

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['192.168.86.75'], '192.168.86.75', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['192.168.86.75', '10.7.4.8'], '192.168.86.75', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['192.168.86.75', '10.7.4.8'], '192.168.83.75', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['192.168.86.75', '10.7.4.8'], '192.168.83.75', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['192.168.86.75', '10.7.4.8'], '192.168.86.75', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Includes, ['192.168.86.75', '10.7.4.8'], '192.168.86.75', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['192.168.86.75'], '192.168.86.72', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['192.168.86.75'], '192.168.86.75', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['192.168.86.75'], '192.168.86.72', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['192.168.0.0/16'], '192.168.86.72', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['192.168.0.0/16'], '192.162.86.72', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['10.0.0.0/24', '192.168.0.0/16'], '192.168.86.72', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['10.0.0.0/24', '192.168.0.0/16'], '172.168.86.72', false);
    }

    public function testDates(): void
    {
        $this->fieldType = RolloutStrategyFieldType::Date;

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['2019-01-01', '2019-02-01'], '2019-02-01', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Includes, ['2019-01-01', '2019-02-01'], '2019-02-01', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['2019-01-01', '2019-02-01'], '2019-02-01', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['2019-01-01', '2019-02-01'], '2019-02-01', false);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['2019-01-01', '2019-02-01'], '2019-02-07', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Includes, ['2019-01-01', '2019-02-01'], '2019-02-07', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['2019-01-01', '2019-02-01'], '2019-02-07', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['2019-01-01', '2019-02-01'], '2019-02-07', true);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, ['2019-01-01', '2019-02-01'], '2019-02-07', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, ['2019-01-01', '2019-02-01'], '2019-02-07', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, ['2019-01-01', '2019-02-01'], '2019-02-01', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2019-01-01', '2019-02-01'], '2017-02-01', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2019-01-01', '2019-02-01'], '2019-02-01', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['2019-01-01', '2019-02-01'], '2019-02-01', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['2019-01-01', '2019-02-01'], '2019-03-01', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['2019-.*'], '2019-03-01', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['2019-.*'], '2017-03-01', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['2019-.*', '(.*)-03-(.*)'], '2017-03-01', true);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::StartsWith, ['2019', '2017'], '2019-02-07', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::StartsWith, ['2019'], '2017-02-07', false);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::EndsWith, ['01'], '2017-02-01', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::EndsWith, ['03', '02', '2017'], '2017-02-01', false);
    }

    public function testNumbers(): void
    {
        $this->fieldType = RolloutStrategyFieldType::Number;

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [10, 5], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [5], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [4], '5', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, [4, 7], '5', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Includes, [4, 7], '5', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, [23, 100923], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, [23, 100923], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, [5], '5', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, [2, 4], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, [2, 5], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, [4, 5], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, [2, 5], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, [8, 7], '5', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Greater, [7, 10], '5', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::GreaterEquals, [6, 7], '5', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, [2, 3], '5', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, [1, -1], '5', false);
    }

    public function testDatetimes(): void
    {
        $this->fieldType = RolloutStrategyFieldType::Datetime;

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2019-02-01T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Includes, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2019-02-01T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2019-02-01T01:01:01Z', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2019-02-01T01:01:01Z', false);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Equals, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2017-02-01T01:01:01Z', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Includes, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2017-02-01T01:01:01Z', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::NotEquals, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2017-02-01T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Excludes, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2017-02-01T01:01:01Z', true);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2016-02-01T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Less, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2020-02-01T01:01:01Z', false);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2019-02-01T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::LessEquals, ['2019-01-01T01:01:01Z', '2019-02-01T01:01:01Z'], '2020-02-01T01:01:01Z', false);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['2019-.*'], '2019-07-06T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['2019-.*'], '2016-07-06T01:01:01Z', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['2019-.*', '(.*)-03-(.*)'], '2019-07-06T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::Regex, ['2019-.*', '(.*)-03-(.*)'], '2014-03-06T01:01:01Z', true);

        $this->assertMatchEquals(RolloutStrategyAttributeConditional::StartsWith, ['2019', '2017'], '2017-03-06T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::StartsWith, ['2019'], '2017-03-06T01:01:01Z', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::EndsWith, [':01Z'], '2017-03-06T01:01:01Z', true);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::EndsWith, ['03', '2017', '01:01'], '2017-03-06T01:01:01Z', false);
        $this->assertMatchEquals(RolloutStrategyAttributeConditional::EndsWith, ['rubbish'], '2017-03-06T01:01:01Z', false);
    }
}
