<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * A SemVer 2.0.0 version, without its build metadata, which has no part in comparing versions.
 *
 * @internal
 */
final class SemVer
{
    /** the longest part that cannot be more than JavaScript's largest integer, which node-semver limits them to */
    private const MAX_INTEGER = 9007199254740991;

    /**
     * @param list<string> $prerelease
     */
    private function __construct(
        public readonly int $major,
        public readonly int $minor,
        public readonly int $patch,
        public readonly array $prerelease,
    ) {
    }

    /**
     * A version, whose minor and patch are 0 if they are missing, and which may start with a v.
     */
    public static function tryParse(string $text): ?self
    {
        $number = '(0|[1-9]\d*)';
        $identifier = '(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9A-Za-z-]*)';
        $prerelease = "(?:-($identifier(?:\\.$identifier)*))?";
        $build = '(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?';
        $pattern = "/^v?$number(?:\\.$number(?:\\.$number$prerelease$build)?)?$/D";
        if (strlen($text) > 256 || preg_match($pattern, $text, $m) !== 1) {
            return null;
        }
        $numbers = [];
        foreach ([$m[1], $m[2] ?? '0', $m[3] ?? '0'] as $part) {
            // a longer one becomes the largest integer PHP has
            if ((int) $part > self::MAX_INTEGER) {
                return null;
            }
            $numbers[] = (int) $part;
        }

        return new self($numbers[0], $numbers[1], $numbers[2], isset($m[4]) ? explode('.', $m[4]) : []);
    }

    /**
     * By SemVer precedence: a pre-release is before its release.
     */
    public function compareTo(self $other): int
    {
        $comparison = [$this->major, $this->minor, $this->patch] <=> [$other->major, $other->minor, $other->patch];
        if ($comparison !== 0) {
            return $comparison;
        }
        if ($this->prerelease === [] || $other->prerelease === []) {
            return ($this->prerelease === [] ? 1 : 0) <=> ($other->prerelease === [] ? 1 : 0);
        }
        foreach ($this->prerelease as $i => $identifier) {
            if (!isset($other->prerelease[$i])) {
                return 1;
            }
            $comparison = self::compareIdentifiers($identifier, $other->prerelease[$i]);
            if ($comparison !== 0) {
                return $comparison;
            }
        }

        return count($this->prerelease) <=> count($other->prerelease);
    }

    public function isPrereleaseOfSameVersion(self $other): bool
    {
        return $this->prerelease !== [] && $this->major === $other->major && $this->minor === $other->minor
            && $this->patch === $other->patch;
    }

    private static function compareIdentifiers(string $a, string $b): int
    {
        $numeric = ctype_digit($a);
        if ($numeric !== ctype_digit($b)) {
            return $numeric ? -1 : 1;
        }

        // numeric ones have no leading zeros, so a longer one is larger, however many digits they have
        return ($numeric ? strlen($a) <=> strlen($b) : 0) ?: strcmp($a, $b) <=> 0;
    }
}
