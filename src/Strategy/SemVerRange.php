<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * A node-semver 7 range, with its default options: comparators (>=1.2.3) joined by spaces (and) and || (or), hyphen
 * ranges (1.2.3 - 2.3.4), x-ranges (1.x, 1.2), tilde (~1.2) and caret (^1.2).
 *
 * @internal
 */
final class SemVerRange
{
    /** a version, any of whose parts may be missing or an x */
    private const PARTIAL =
        '([v=]*)(0|[1-9]\d*|x|X|\*)(?:\.(0|[1-9]\d*|x|X|\*)(?:\.(0|[1-9]\d*|x|X|\*)(-' . self::IDENTIFIER
        . '(?:\.' . self::IDENTIFIER . ')*)?)?)?';

    private const IDENTIFIER = '(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9A-Za-z-]*)';

    /** lower than every version, pre-releases included, so nothing is below it */
    private const LOWEST = '0.0.0-0';

    /**
     * @param list<list<array{string, SemVer}>> $alternatives lists of the comparators that must all be satisfied
     */
    private function __construct(private readonly array $alternatives)
    {
    }

    public static function tryParse(string $range): ?self
    {
        $alternatives = [];
        foreach (explode('||', $range) as $alternative) {
            $comparators = self::comparators(trim($alternative));
            if ($comparators === null) {
                return null;
            }
            $alternatives[] = $comparators;
        }

        // one that allows any version stands for the whole range, so the pre-releases others name are not in it
        return new self(in_array([], $alternatives, true) ? [[]] : $alternatives);
    }

    public function test(SemVer $version): bool
    {
        foreach ($this->alternatives as $comparators) {
            if (self::testAll($comparators, $version)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{string, SemVer}> $comparators
     */
    private static function testAll(array $comparators, SemVer $version): bool
    {
        // a pre-release is only in a range that names a pre-release of the same version
        $allowed = $version->prerelease === [];
        foreach ($comparators as [$operator, $limit]) {
            $comparison = $version->compareTo($limit);
            $satisfied = match ($operator) {
                '>' => $comparison > 0,
                '>=' => $comparison >= 0,
                '<' => $comparison < 0,
                '<=' => $comparison <= 0,
                default => $comparison === 0,
            };
            if (!$satisfied) {
                return false;
            }
            $allowed = $allowed || $limit->isPrereleaseOfSameVersion($version);
        }

        return $allowed;
    }

    /**
     * @return list<array{string, SemVer}>|null null if it is not a range
     */
    private static function comparators(string $text): ?array
    {
        // build metadata is ignored, after a partial version too
        $text = (string) preg_replace('/\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*/', '', $text);
        $isHyphenRange = preg_match('/^([^\s<>~^]+)\s+-\s+([^\s<>~^]+)$/D', $text, $m) === 1;
        if ($isHyphenRange) {
            $texts = ['>=' . $m[1], '<=' . $m[2]];
        } else {
            // an operator may be followed by spaces
            $joined = (string) preg_replace('/([<>=~^])\s+/', '$1', $text);
            $texts = $joined === '' ? [] : (array) preg_split('/\s+/', $joined);
        }

        $comparators = [];
        foreach ($texts as $comparator) {
            $limits = self::limits((string) $comparator, $isHyphenRange);
            if ($limits === null) {
                return null;
            }
            foreach ($limits as [$operator, $limit]) {
                $version = SemVer::tryParse($limit);
                if ($version === null) {
                    return null;
                }
                if ($operator !== '>=' || $limit !== '0.0.0') { // which any version is
                    $comparators[] = [$operator, $version];
                }
            }
        }

        return $comparators;
    }

    /**
     * One comparator, however it is written, as the plain comparisons it stands for: none if it allows any version.
     *
     * @return list<array{string, string}>|null null if it is not a comparator
     */
    private static function limits(string $comparator, bool $inHyphenRange): ?array
    {
        $pattern = '/^(~>?|\^|[<>]?=?)' . self::PARTIAL . '$/D';
        if (preg_match($pattern, $comparator, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }
        $operator = (string) $m[1];
        $isPlain = $operator === '' || strpbrk($operator, '~^') === false;
        $parts = [];
        $afterX = false;
        foreach ([$m[3], $m[4], $m[5]] as $part) {
            if ($part === null || !ctype_digit($part)) {
                $afterX = true; // and whatever follows is any number too
            } elseif (!$afterX) {
                if ((int) $part > SemVer::MAX_INTEGER) {
                    return null;
                }
                $parts[] = (int) $part;
            } elseif ($isPlain && !$inHyphenRange) {
                return null; // 1.x.2
            }
        }
        $given = count($parts);
        [$major, $minor, $patch] = $parts + [0, 0, 0];
        $version = "$major.$minor.$patch" . ($given === 3 ? $m[6] : '');

        if ($given === 0) {
            return $operator === '<' || $operator === '>' ? [['<', self::LOWEST]] : [];
        }

        // the first version after all those that start with the parts given, and before its pre-releases
        $next = match ($given) {
            1 => self::before($major + 1),
            2 => self::before($major, $minor + 1),
            default => self::before($major, $minor, $patch + 1),
        };

        if ($operator === '^') {
            $end = match (true) {
                $major > 0 || $given === 1 => self::before($major + 1),
                $minor > 0 || $given === 2 => self::before($major, $minor + 1),
                default => $next,
            };

            return [['>=', $version], ['<', $end]];
        }
        if (!$isPlain) {
            return [['>=', $version], ['<', $given === 1 ? $next : self::before($major, $minor + 1)]];
        }
        if ($given === 3) {
            // a second operator (>==1.2.3) is only overlooked before a partial version, or the last of a hyphen range
            // if it is a pre-release
            if ($m[2] !== '' && $m[2] !== 'v' && !($inHyphenRange && $operator === '<=' && $m[6] !== null)) {
                return null;
            }

            return [[$operator, $version]];
        }

        return match ($operator) {
            '>' => [['>=', substr($next, 0, -2)]],
            '>=' => [['>=', $version]],
            '<' => [['<', $version . '-0']],
            '<=' => [['<', $next]],
            default => [['>=', $version], ['<', $next]],
        };
    }

    private static function before(int $major, int $minor = 0, int $patch = 0): string
    {
        return "$major.$minor.$patch-0";
    }
}
