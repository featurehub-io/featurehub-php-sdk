<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Strategy;

/**
 * An IPv4 block, or a single address, written in any of the ways the netmask npm package the other SDKs follow
 * accepts: 10.0.0.0/8, 172.16.0.0/255.240.0.0 or 10.0.0.1, with shorter addresses (10.1 is 10.0.0.1) and octal (012)
 * and hexadecimal (0x0a) parts.
 *
 * @internal
 */
final class Ipv4Block
{
    private function __construct(private readonly int $first, private readonly int $last)
    {
    }

    public static function tryParse(string $text): ?self
    {
        [$address, $mask] = explode('/', $text, 3) + [1 => ''];
        $address = self::address($address);
        $mask = self::mask($mask);
        if ($address === null || $mask === null) {
            return null;
        }

        return new self($address & $mask, $address & $mask | ~$mask & 0xffffffff);
    }

    public function contains(self $other): bool
    {
        return $other->first >= $this->first && $other->last <= $this->last;
    }

    private static function mask(string $mask): ?int
    {
        if ($mask === '') {
            return 0xffffffff;
        }
        if (str_contains($mask, '.')) {
            $long = self::address($mask);
            // only ones and then only zeros
            $zeros = $long === null ? 1 : ~$long & 0xffffffff;

            return ($zeros & ($zeros + 1)) === 0 ? $long : null;
        }
        if (preg_match('/^\d{1,2}$/D', $mask) !== 1 || (int) $mask > 32) {
            return null;
        }

        return 0xffffffff << (32 - (int) $mask) & 0xffffffff;
    }

    private static function address(string $address): ?int
    {
        $parts = [];
        foreach (explode('.', $address) as $part) {
            $number = match (1) {
                preg_match('/^0x[0-9a-f]{1,15}$/Di', $part) => hexdec($part),
                preg_match('/^0[0-7]{1,15}$/D', $part) => octdec($part),
                preg_match('/^(0|[1-9]\d{0,15})$/D', $part) => (int) $part,
                default => null,
            };
            if ($number === null) {
                return null;
            }
            $parts[] = (int) $number;
        }
        if (count($parts) > 4) {
            return null;
        }

        // the last part covers all the bytes that are left
        $last = array_pop($parts);
        $long = 0;
        foreach ($parts as $part) {
            if ($part > 0xff) {
                return null;
            }
            $long = $long << 8 | $part;
        }
        $bits = 8 * (4 - count($parts));

        return $last < 1 << $bits ? $long << $bits | $last : null;
    }
}
