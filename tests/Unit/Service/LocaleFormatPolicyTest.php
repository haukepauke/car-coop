<?php

namespace App\Tests\Unit\Service;

use App\Service\LocaleFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocaleFormatPolicyTest extends TestCase
{
    public static function halfwayAmounts(): iterable
    {
        yield [0.125, 2, '0,13'];
        yield [-0.125, 2, '-0,13'];
        yield [0.3125, 3, '0,313'];
        yield [-0.3125, 3, '-0,313'];
    }

    #[DataProvider('halfwayAmounts')]
    public function testLocalePreservesHalfUpRounding(float $amount, int $digits, string $expected): void
    {
        $formatter = new LocaleFormatter('de_DE');
        self::assertSame($expected, $formatter->formatDecimal($amount, $digits));
        $money = $formatter->formatMoney($amount, 'EUR', $digits);
        self::assertSame($expected . ' €', preg_replace('/\s/u', ' ', $money));
    }

    public function testChangingCurrencyAndPrecisionKeepsTheRequestedDigits(): void
    {
        $formatter = new LocaleFormatter('en-US');
        self::assertSame('$0.313', $formatter->formatMoney(0.3125, 'USD', 3));
        self::assertSame('£0.313', $formatter->formatMoney(0.3125, 'GBP', 3));
        self::assertSame('€0.31', $formatter->formatMoney(0.3125, 'EUR'));
        self::assertSame('$0.313', $formatter->formatMoney(0.3125, 'USD', 3));
    }

    public function testNoOverridePreservesTheTwoLegacyRoundingBehaviours(): void
    {
        $formatter = new LocaleFormatter();
        self::assertSame('0.13 $', $formatter->formatMoney(0.125, 'USD'));
        self::assertSame('$0.12', $formatter->formatMoney(0.125, 'USD', fallbackLocale: 'en_US'));
        self::assertSame('1,234.56', $formatter->formatDecimal(1234.56));
    }

    public function testInvalidLocaleIsRejectedBeforeRendering(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new LocaleFormatter('bogus');
    }
}
