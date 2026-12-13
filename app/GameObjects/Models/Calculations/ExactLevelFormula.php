<?php

namespace OGame\GameObjects\Models\Calculations;

/**
 * Exact evaluation of floor(base * multiplier * factor^exponent) for an integer base and multiplier and a decimal
 * factor (at most 6 decimals, e.g. 1.21 or 1.021).
 *
 * Lifeform costs and energy use multiply a power by the level, so float arithmetic lands just below an exact
 * integer surprisingly often (e.g. 5000 * 1.7^2 * 3 = 43350 evaluates to 43349.99999999999), and a plain floor()
 * is then off by one. This helper multiplies exact integers (in base-10^9 limbs, no bcmath/gmp needed) and drops
 * the decimal places at the end, so the result is the true floor.
 */
class ExactLevelFormula
{
    private const LIMB = 1000000000;

    /**
     * Decimals kept of a scale (see floorBaseTimesPowerScaled()).
     */
    private const SCALE_DECIMALS = 9;

    private const SCALE_DENOMINATOR = 1000000000;

    /**
     * @param int $base Non-negative integer base value.
     * @param float $factor Decimal factor with at most 6 decimals.
     * @param int $exponent Non-negative exponent.
     * @param int $multiplier Non-negative integer multiplier (the level for lifeform costs).
     * @return float The exact floor, as a float (values above 2^53 lose precision only in the conversion).
     */
    public static function floorBaseTimesPower(int $base, float $factor, int $exponent, int $multiplier = 1): float
    {
        if ($base <= 0 || $multiplier <= 0 || $exponent < 0) {
            return 0.0;
        }

        [$numerator, $decimals] = self::decimalParts($factor);

        $limbs = self::fromInt($base);
        $limbs = self::multiply($limbs, $multiplier);
        for ($i = 0; $i < $exponent; $i++) {
            $limbs = self::multiply($limbs, $numerator);
        }

        $digits = self::toDecimalString($limbs);
        $drop = $decimals * $exponent;
        if ($drop >= strlen($digits)) {
            return 0.0;
        }

        return (float)substr($digits, 0, strlen($digits) - $drop);
    }

    /**
     * Exact floor(base * multiplier * factor^exponent * scale) for a scale in [0, 1] (a cost after a discount,
     * scale = 1 - discount). The scale is taken to 9 decimals, which holds every sum of per-level discounts exactly.
     *
     * @param int $base Non-negative integer base value.
     * @param float $factor Decimal factor with at most 6 decimals.
     * @param int $exponent Non-negative exponent.
     * @param int $multiplier Non-negative integer multiplier.
     * @param float $scale Scale in [0, 1].
     * @return float
     */
    public static function floorBaseTimesPowerScaled(int $base, float $factor, int $exponent, int $multiplier, float $scale): float
    {
        $scaleNumerator = (int)round(max(0.0, min(1.0, $scale)) * self::SCALE_DENOMINATOR);
        if ($base <= 0 || $multiplier <= 0 || $exponent < 0 || $scaleNumerator <= 0) {
            return 0.0;
        }

        [$numerator, $decimals] = self::decimalParts($factor);

        $limbs = self::fromInt($base);
        $limbs = self::multiply($limbs, $multiplier);
        $limbs = self::multiply($limbs, $scaleNumerator);
        for ($i = 0; $i < $exponent; $i++) {
            $limbs = self::multiply($limbs, $numerator);
        }

        $digits = self::toDecimalString($limbs);
        $drop = $decimals * $exponent + self::SCALE_DECIMALS;
        if ($drop >= strlen($digits)) {
            return 0.0;
        }

        return (float)substr($digits, 0, strlen($digits) - $drop);
    }

    /**
     * Split a decimal factor into an integer numerator and its number of decimals: 1.021 => [1021, 3].
     *
     * @param float $factor
     * @return array{int, int}
     */
    private static function decimalParts(float $factor): array
    {
        $text = rtrim(rtrim(number_format($factor, 6, '.', ''), '0'), '.');
        $dot = strpos($text, '.');
        if ($dot === false) {
            return [(int)$text, 0];
        }

        $fraction = substr($text, $dot + 1);

        return [(int)(substr($text, 0, $dot) . $fraction), strlen($fraction)];
    }

    /**
     * @param int $value
     * @return array<int, int> Little-endian base-10^9 limbs.
     */
    private static function fromInt(int $value): array
    {
        $limbs = [];
        do {
            $limbs[] = $value % self::LIMB;
            $value = intdiv($value, self::LIMB);
        } while ($value > 0);

        return $limbs;
    }

    /**
     * @param array<int, int> $limbs
     * @param int $multiplier Must stay below ~9.2e9 so limb * multiplier + carry fits in an int.
     * @return array<int, int>
     */
    private static function multiply(array $limbs, int $multiplier): array
    {
        $carry = 0;
        foreach ($limbs as $index => $limb) {
            $product = $limb * $multiplier + $carry;
            $limbs[$index] = $product % self::LIMB;
            $carry = intdiv($product, self::LIMB);
        }
        while ($carry > 0) {
            $limbs[] = $carry % self::LIMB;
            $carry = intdiv($carry, self::LIMB);
        }

        return $limbs;
    }

    /**
     * @param array<int, int> $limbs
     * @return string
     */
    private static function toDecimalString(array $limbs): string
    {
        $text = (string)$limbs[count($limbs) - 1];
        for ($i = count($limbs) - 2; $i >= 0; $i--) {
            $text .= str_pad((string)$limbs[$i], 9, '0', STR_PAD_LEFT);
        }

        return $text;
    }
}
