<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public static function of(string|int|float $amount, int $scale = 2): int
    {
        $value = trim((string) $amount);
        if ($value === '' || ! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('Importe monetario inválido.');
        }
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad($fraction, $scale + 1, '0');
        $minor = (int) ($whole.substr($fraction, 0, $scale));
        if ((int) $fraction[$scale] >= 5) {
            $minor++;
        }

        return $negative ? -$minor : $minor;
    }

    public static function format(int $minor, int $scale = 2): string
    {
        $negative = $minor < 0;
        $minor = abs($minor);
        $factor = 10 ** $scale;
        $whole = intdiv($minor, $factor);
        $fraction = str_pad((string) ($minor % $factor), $scale, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    public static function add(string|int|float $left, string|int|float $right, int $scale = 2): string
    {
        return self::format(self::of($left, $scale) + self::of($right, $scale), $scale);
    }

    public static function sub(string|int|float $left, string|int|float $right, int $scale = 2): string
    {
        return self::format(self::of($left, $scale) - self::of($right, $scale), $scale);
    }

    public static function mul(string|int|float $left, string|int|float $right, int $scale = 2): string
    {
        $precision = 4;
        $product = self::of($left, $precision) * self::of($right, $precision);
        $divisor = 10 ** (($precision * 2) - $scale);
        $negative = $product < 0;
        $product = abs($product);
        $rounded = intdiv($product + intdiv($divisor, 2), $divisor);

        return self::format($negative ? -$rounded : $rounded, $scale);
    }

    public static function percent(string|int|float $base, string|int|float $rate, int $scale = 2): string
    {
        $product = self::of($base, $scale) * self::of($rate, $scale);
        $divisor = 100 * (10 ** $scale);
        $negative = $product < 0;
        $product = abs($product);
        $rounded = intdiv($product + intdiv($divisor, 2), $divisor);

        return self::format($negative ? -$rounded : $rounded, $scale);
    }

    public static function cmp(string|int|float $left, string|int|float $right, int $scale = 2): int
    {
        return self::of($left, $scale) <=> self::of($right, $scale);
    }
}
