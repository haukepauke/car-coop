<?php

namespace App\Tests\Unit\Service;

use App\Service\LocaleFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LocaleFormatterTest extends TestCase
{
    private function date(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-05 20:07:00', new \DateTimeZone('UTC'));
    }

    // ── default (no format locale): the formats the app has always shown ─────

    public static function unsetLocales(): array
    {
        return [
            'null'       => [null],
            'empty'      => [''],
            'whitespace' => ['  '],
        ];
    }

    #[DataProvider('unsetLocales')]
    public function testUnsetLocaleMeansLegacyFormats(?string $locale): void
    {
        $formatter = new LocaleFormatter($locale);

        $this->assertNull($formatter->getFormatLocale());
        $this->assertSame('05.12.2026', $formatter->formatDate($this->date()));
        $this->assertSame('05.12.2026 20:07', $formatter->formatDateTime($this->date()));
        $this->assertSame('1,234.56 €', $formatter->formatMoney(1234.56, 'EUR'));
    }

    public function testDefaultConstructorIsLegacy(): void
    {
        $this->assertNull((new LocaleFormatter())->getFormatLocale());
    }

    public function testLegacyMoneyMatchesNumberFormatPlusSymbol(): void
    {
        $formatter = new LocaleFormatter();

        $this->assertSame('1,234.56 $', $formatter->formatMoney(1234.56, 'USD'));
        $this->assertSame('0.300 €', $formatter->formatMoney(0.3, 'EUR', 3));
        $this->assertSame('-5.00 £', $formatter->formatMoney(-5, 'GBP'));
        $this->assertSame('12.50 zł', $formatter->formatMoney('12.5', 'PLN'));
        $this->assertSame('0.00 €', $formatter->formatMoney(null, 'EUR'));
    }

    public function testLegacyMoneyWithNullDecimalsKeepsTheRawNumber(): void
    {
        // Templates used to print some integer totals unformatted: "1234 €".
        $this->assertSame('1234 €', (new LocaleFormatter())->formatMoney(1234, 'EUR', null));
    }

    public function testLegacyResolveLocaleReturnsFallback(): void
    {
        $formatter = new LocaleFormatter();

        $this->assertSame('de', $formatter->resolveLocale('de'));
        $this->assertNull($formatter->resolveLocale(null));
    }

    // ── en_US ────────────────────────────────────────────────────────────────

    public function testEnUsDate(): void
    {
        $this->assertSame('12/05/2026', (new LocaleFormatter('en_US'))->formatDate($this->date()));
    }

    public function testEnUsDateTime(): void
    {
        // ICU separates the time from AM/PM with a (narrow) no-break space; normalise it.
        $formatted = (new LocaleFormatter('en_US'))->formatDateTime($this->date());
        $this->assertSame('12/05/2026, 8:07 PM', preg_replace('/\s/u', ' ', $formatted));
    }

    public function testEnUsMoney(): void
    {
        $formatter = new LocaleFormatter('en_US');

        $this->assertSame('$1,234.56', $formatter->formatMoney(1234.56, 'USD'));
        $this->assertSame('$0.123', $formatter->formatMoney(0.1234, 'USD', 3));
        $this->assertSame('-$5.00', $formatter->formatMoney(-5, 'USD'));
        $this->assertSame('$1,234', $formatter->formatMoney(1234, 'USD', null));
        $this->assertSame('$12.50', $formatter->formatMoney(12.5, 'USD', null));
        $this->assertSame('€1,234.56', $formatter->formatMoney(1234.56, 'EUR'));
    }

    public function testEnUsResolveLocaleOverridesFallback(): void
    {
        $formatter = new LocaleFormatter('en_US');

        $this->assertSame('en_US', $formatter->getFormatLocale());
        $this->assertSame('en_US', $formatter->resolveLocale('de'));
    }

    // ── another locale, to show the option is not en_US-only ─────────────────

    public function testDeDeFollowsTheLocale(): void
    {
        $formatter = new LocaleFormatter('de_DE');

        $this->assertSame('05.12.2026', $formatter->formatDate($this->date()));
        $this->assertSame('1.234,56 €', preg_replace('/\s/u', ' ', $formatter->formatMoney(1234.56, 'EUR')));
    }

    public function testDateKeepsTheDateTimeZone(): void
    {
        $date = new \DateTimeImmutable('2026-12-05 23:30:00', new \DateTimeZone('America/Los_Angeles'));

        $this->assertSame('12/05/2026', (new LocaleFormatter('en_US'))->formatDate($date));
        $this->assertSame('05.12.2026', (new LocaleFormatter())->formatDate($date));
    }
}
