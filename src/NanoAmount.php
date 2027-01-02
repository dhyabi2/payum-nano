<?php

declare(strict_types=1);

namespace PayumNano;

use Payum\Core\Exception\InvalidArgumentException;
use function is_finite;
use function ltrim;
use function preg_match;
use function round;
use function rtrim;
use function sprintf;
use function str_pad;
use function str_repeat;
use function strcmp;
use function strlen;
use function substr;
use const STR_PAD_LEFT;

/**
 * Converts a payment's XNO amount to raw, the unit Nano accounts hold (1 XNO = 10^30 raw).
 *
 * A payment's total is in minor units of XNO, and this gateway reads one minor unit as 10^-6 XNO
 * (one micro-XNO, 10^24 raw), so 1.5 XNO is a total of 1500000. All arithmetic is on decimal strings.
 */
final class NanoAmount
{
    public const CURRENCY = 'XNO';

    public const MINOR_UNIT_DECIMALS = 6;

    public const MAX_RAW = '340282366920938463463374607431768211455';

    private const RAW_DECIMALS = 30;

    /**
     * @param int|string $amount the payment's total, in minor units of XNO
     */
    public static function toRaw(string $currency, int|string $amount): string
    {
        if (self::CURRENCY !== $currency) {
            throw new InvalidArgumentException(sprintf('The Nano gateway takes payments in %s only, not %s.', self::CURRENCY, $currency));
        }

        $amount = (string) $amount;

        if (1 !== preg_match('/^[1-9][0-9]*$/D', $amount)) {
            throw new InvalidArgumentException(sprintf('A Nano payment needs a positive whole number of minor units, not %s.', $amount));
        }

        $raw = $amount . str_repeat('0', self::RAW_DECIMALS - self::MINOR_UNIT_DECIMALS);

        if (1 === self::compare($raw, self::MAX_RAW)) {
            throw new InvalidArgumentException(sprintf('%s raw is more than a Nano account can hold (2^128 - 1 raw).', $raw));
        }

        return $raw;
    }

    /**
     * A raw amount written in XNO for people to read, such as "1.5" or "0.000001", with every digit kept.
     */
    public static function rawToXno(string $raw): string
    {
        if (1 !== preg_match('/^[0-9]+$/D', $raw)) {
            throw new InvalidArgumentException(sprintf('%s is not a raw amount.', $raw));
        }

        $raw = str_pad(ltrim($raw, '0'), self::RAW_DECIMALS + 1, '0', STR_PAD_LEFT);
        $fraction = rtrim(substr($raw, -self::RAW_DECIMALS), '0');

        return substr($raw, 0, -self::RAW_DECIMALS) . ('' === $fraction ? '' : '.' . $fraction);
    }

    /**
     * The whole number of micro-XNO that $minorUnits of a currency with $exponent decimals is worth at $xnoPerUnit,
     * rounded half up.
     *
     * @param int|string $minorUnits the payment's total in the currency's minor units (cents for EUR)
     */
    public static function fromFiat(int|string $minorUnits, int $exponent, float $xnoPerUnit): int
    {
        if (1 !== preg_match('/^[1-9][0-9]*$/D', (string) $minorUnits)) {
            throw new InvalidArgumentException(sprintf('A Nano payment needs a positive whole number of minor units, not %s.', $minorUnits));
        }

        if ($exponent < 0 || $exponent > 8 || ! is_finite($xnoPerUnit) || $xnoPerUnit <= 0) {
            throw new InvalidArgumentException('A conversion to XNO needs a currency exponent from 0 to 8 and a positive rate.');
        }

        $microXno = round((float) $minorUnits * $xnoPerUnit * 10 ** (self::MINOR_UNIT_DECIMALS - $exponent));

        // Above 2^53 a float no longer holds every whole number, so the amount could not be trusted.
        if ($microXno < 1 || $microXno > 9007199254740991) {
            throw new InvalidArgumentException(sprintf('%s minor units at %s XNO per unit is not an amount this gateway can charge.', $minorUnits, $xnoPerUnit));
        }

        return (int) $microXno;
    }

    /**
     * Compares two non-negative integers written in decimal, the way the spaceship operator would.
     */
    public static function compare(string $left, string $right): int
    {
        foreach ([$left, $right] as $value) {
            if (1 !== preg_match('/^[0-9]+$/D', $value)) {
                throw new InvalidArgumentException(sprintf('%s is not a raw amount.', $value));
            }
        }

        $left = ltrim($left, '0');
        $right = ltrim($right, '0');

        return (strlen($left) <=> strlen($right)) ?: (strcmp($left, $right) <=> 0);
    }
}
