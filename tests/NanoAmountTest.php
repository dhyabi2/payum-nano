<?php

declare(strict_types=1);

namespace PayumNano\Tests;

use Payum\Core\Exception\InvalidArgumentException;
use PayumNano\NanoAmount;
use PHPUnit\Framework\TestCase;
use const INF;
use const NAN;
use const PHP_INT_MAX;

final class NanoAmountTest extends TestCase
{
    /**
     * @return iterable<string, array{int|string, string}>
     */
    public static function provideAmounts(): iterable
    {
        yield 'one minor unit' => [1, '1000000000000000000000000'];
        yield 'one XNO' => [1000000, '1000000000000000000000000000000'];
        yield 'one and a half XNO' => [1500000, '1500000000000000000000000000000'];
        yield 'every digit kept' => [123456789012345, '123456789012345000000000000000000000000'];
        yield 'the most an account can hold, rounded down to a minor unit' => ['340282366920938', '340282366920938000000000000000000000000'];
    }

    /**
     * @dataProvider provideAmounts
     */
    public function testShouldConvertMinorUnitsToRawExactly(int|string $minorUnits, string $raw): void
    {
        $this->assertSame($raw, NanoAmount::toRaw('XNO', $minorUnits));
    }

    public function testShouldRefuseMoreThanAnAccountCanHold(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('2^128 - 1');

        NanoAmount::toRaw('XNO', '340282366920939');
    }

    public function testShouldRefuseTheLargestIntegerAmount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        NanoAmount::toRaw('XNO', PHP_INT_MAX);
    }

    public function testShouldRefuseAnotherCurrency(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('XNO only, not EUR');

        NanoAmount::toRaw('EUR', 100);
    }

    public function testShouldRefuseZero(): void
    {
        $this->expectException(InvalidArgumentException::class);

        NanoAmount::toRaw('XNO', 0);
    }

    public function testShouldRefuseANegativeAmount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        NanoAmount::toRaw('XNO', -1);
    }

    /**
     * @return iterable<string, array{int|string, int, float, int}>
     */
    public static function provideFiat(): iterable
    {
        yield '10.00 EUR at 5.39715787' => [1000, 2, 5.39715787, 53971579];
        yield '1 cent at 5.4' => [1, 2, 5.4, 54000];
        yield '1000 JPY at 0.03' => [1000, 0, 0.03, 30000000];
        yield '1.000 KWD at 17.5' => ['1000', 3, 17.5, 17500000];
        yield 'half a micro-XNO rounds up' => [1, 2, 0.00005, 1];
    }

    /**
     * @dataProvider provideFiat
     */
    public function testShouldPriceAFiatTotalInMicroXno(int|string $minorUnits, int $exponent, float $rate, int $microXno): void
    {
        $this->assertSame($microXno, NanoAmount::fromFiat($minorUnits, $exponent, $rate));
    }

    /**
     * @return iterable<string, array{int|string, int, float}>
     */
    public static function provideUnpriceable(): iterable
    {
        yield 'zero total' => [0, 2, 5.4];
        yield 'negative total' => [-100, 2, 5.4];
        yield 'zero rate' => [100, 2, 0.0];
        yield 'negative rate' => [100, 2, -1.0];
        yield 'infinite rate' => [100, 2, INF];
        yield 'not a number' => [100, 2, NAN];
        yield 'less than half a micro-XNO' => [1, 2, 0.00004];
        yield 'more than a float holds exactly' => ['900000000000000', 2, 5000.0];
        yield 'a made-up exponent' => [100, 12, 5.4];
    }

    /**
     * @dataProvider provideUnpriceable
     */
    public function testShouldRefuseAFiatTotalItCannotPrice(int|string $minorUnits, int $exponent, float $rate): void
    {
        $this->expectException(InvalidArgumentException::class);

        NanoAmount::fromFiat($minorUnits, $exponent, $rate);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRaw(): iterable
    {
        yield 'one and a half XNO' => ['1500000000000000000000000000000', '1.5'];
        yield 'one XNO' => ['1000000000000000000000000000000', '1'];
        yield 'one micro-XNO' => ['1000000000000000000000000', '0.000001'];
        yield 'one raw' => ['1', '0.000000000000000000000000000001'];
        yield 'nothing' => ['0', '0'];
        yield 'every digit' => ['53972216000000000000000000000001', '53.972216000000000000000000000001'];
        yield 'the most an account can hold' => [NanoAmount::MAX_RAW, '340282366.920938463463374607431768211455'];
    }

    /**
     * @dataProvider provideRaw
     */
    public function testShouldWriteRawInXnoWithEveryDigit(string $raw, string $xno): void
    {
        $this->assertSame($xno, NanoAmount::rawToXno($raw));
    }

    public function testShouldCompareRawAmountsBeyondIntegerRange(): void
    {
        $this->assertSame(0, NanoAmount::compare(NanoAmount::MAX_RAW, '0' . NanoAmount::MAX_RAW));
        $this->assertSame(1, NanoAmount::compare(NanoAmount::MAX_RAW, '340282366920938463463374607431768211454'));
        $this->assertSame(-1, NanoAmount::compare('999999999999999999999999999999', '1000000000000000000000000000000'));
        $this->assertSame(1, NanoAmount::compare('1000000000000000000000000000001', '1000000000000000000000000000000'));
        $this->assertSame(0, NanoAmount::compare('0', '000'));
    }

    public function testShouldRefuseToCompareSomethingThatIsNotARawAmount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        NanoAmount::compare('1e30', '1');
    }
}
