<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

class Murmur3PercentageCalculator implements PercentageCalculator
{
    private const MAX_PERCENTAGE = 1000000;
    private const SEED = 0;

    public function determineClientPercentage(string $percentageText, string $featureId): float
    {
        $result = self::murmurhash3($percentageText . $featureId, self::SEED);
        return floor($result / pow(2, 32) * self::MAX_PERCENTAGE);
    }

    /**
     * MurmurHash3 32-bit implementation.
     * Produces unsigned 32-bit integer hash compatible with Python's murmurhash2.murmurhash3.
     */
    private static function murmurhash3(string $key, int $seed): int
    {
        $c1 = 0xcc9e2d51;
        $c2 = 0x1b873593;

        $h1 = $seed;
        $len = strlen($key);
        $nblocks = intdiv($len, 4);

        // Body
        for ($i = 0; $i < $nblocks; $i++) {
            $k1 = unpack('V', substr($key, $i * 4, 4))[1];

            $k1 = self::multiply32($k1, $c1);
            $k1 = self::rotl32($k1, 15);
            $k1 = self::multiply32($k1, $c2);

            $h1 ^= $k1;
            $h1 = self::rotl32($h1, 13);
            $h1 = self::add32(self::multiply32($h1, 5), 0xe6546b64);
        }

        // Tail
        $tail = substr($key, $nblocks * 4);
        $k1 = 0;

        switch (strlen($tail)) {
            case 3:
                $k1 ^= ord($tail[2]) << 16;
                // no break
            case 2:
                $k1 ^= ord($tail[1]) << 8;
                // no break
            case 1:
                $k1 ^= ord($tail[0]);
                $k1 = self::multiply32($k1, $c1);
                $k1 = self::rotl32($k1, 15);
                $k1 = self::multiply32($k1, $c2);
                $h1 ^= $k1;
        }

        // Finalization
        $h1 ^= $len;
        $h1 = self::fmix32($h1);

        return $h1 & 0xFFFFFFFF;
    }

    private static function multiply32(int $a, int $b): int
    {
        // Handle 32-bit multiplication on 64-bit PHP
        $a &= 0xFFFFFFFF;
        $b &= 0xFFFFFFFF;

        $aLo = $a & 0xFFFF;
        $aHi = ($a >> 16) & 0xFFFF;
        $bLo = $b & 0xFFFF;
        $bHi = ($b >> 16) & 0xFFFF;

        $result = ($aLo * $bLo) + ((($aLo * $bHi + $aHi * $bLo) & 0xFFFF) << 16);
        return $result & 0xFFFFFFFF;
    }

    private static function add32(int $a, int $b): int
    {
        return ($a + $b) & 0xFFFFFFFF;
    }

    private static function rotl32(int $x, int $r): int
    {
        $x &= 0xFFFFFFFF;
        return (($x << $r) | ($x >> (32 - $r))) & 0xFFFFFFFF;
    }

    private static function fmix32(int $h): int
    {
        $h &= 0xFFFFFFFF;
        $h ^= ($h >> 16) & 0xFFFFFFFF;
        $h = self::multiply32($h, 0x85ebca6b);
        $h ^= ($h >> 13) & 0xFFFFFFFF;
        $h = self::multiply32($h, 0xc2b2ae35);
        $h ^= ($h >> 16) & 0xFFFFFFFF;
        return $h & 0xFFFFFFFF;
    }
}
