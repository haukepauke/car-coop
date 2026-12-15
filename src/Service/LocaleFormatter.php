<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Formats dates and money for display.
 *
 * Without a format locale (APP_FORMAT_LOCALE unset or empty) every method returns exactly
 * what the application has always shown: dates as d.m.Y and money as "1,234.56 €".
 * With a format locale such as en_US, dates and money follow that locale through ICU
 * ("12/05/2026", "$1,234.56").
 */
class LocaleFormatter
{
    public const LEGACY_DATE_FORMAT     = 'd.m.Y';
    public const LEGACY_DATETIME_FORMAT = 'd.m.Y H:i';

    private const DATE_SKELETON     = 'yyyyMMdd';
    private const DATETIME_SKELETON = 'yyyyMMddjjmm';

    private readonly ?string $formatLocale;

    public function __construct(
        #[Autowire('%app.format_locale%')] ?string $formatLocale = null,
    ) {
        $formatLocale       = $formatLocale === null ? '' : trim($formatLocale);
        $this->formatLocale = $formatLocale === '' ? null : $formatLocale;
    }

    /**
     * The configured format locale, or null when the legacy formats are in use.
     */
    public function getFormatLocale(): ?string
    {
        return $this->formatLocale;
    }

    /**
     * The locale to hand to an intl formatter (format_currency, format_datetime, ...):
     * the configured format locale if there is one, else the given fallback (usually the user's locale).
     */
    public function resolveLocale(?string $fallback): ?string
    {
        return $this->formatLocale ?? $fallback;
    }

    public function formatDate(\DateTimeInterface $date): string
    {
        if ($this->formatLocale === null) {
            return $date->format(self::LEGACY_DATE_FORMAT);
        }

        return $this->formatWithSkeleton($date, self::DATE_SKELETON);
    }

    public function formatDateTime(\DateTimeInterface $date): string
    {
        if ($this->formatLocale === null) {
            return $date->format(self::LEGACY_DATETIME_FORMAT);
        }

        return $this->formatWithSkeleton($date, self::DATETIME_SKELETON);
    }

    /**
     * @param int|null $decimals Fraction digits. Null keeps the number as it is in legacy mode
     *                           (for values the templates used to print unformatted) and uses
     *                           0 digits for integers and 2 otherwise in locale mode.
     */
    public function formatMoney(int|float|string|null $amount, string $currency, ?int $decimals = 2): string
    {
        $amount ??= 0;

        if ($this->formatLocale === null) {
            $number = $decimals === null
                ? (string) $amount
                : number_format((float) $amount, $decimals, '.', ',');

            return $number . ' ' . CurrencyService::getSymbol($currency);
        }

        if ($decimals === null) {
            $decimals = is_int($amount) ? 0 : 2;
        }

        $formatter = new \NumberFormatter($this->formatLocale, \NumberFormatter::CURRENCY);
        $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

        $formatted = $formatter->formatCurrency((float) $amount, $currency);
        if ($formatted === false) {
            throw new \RuntimeException(sprintf('Cannot format %s %s for locale "%s": %s', $amount, $currency, $this->formatLocale, $formatter->getErrorMessage()));
        }

        return $formatted;
    }

    private function formatWithSkeleton(\DateTimeInterface $date, string $skeleton): string
    {
        $pattern   = (new \IntlDatePatternGenerator($this->formatLocale))->getBestPattern($skeleton);
        $formatter = new \IntlDateFormatter(
            $this->formatLocale,
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            $date->getTimezone(),
            \IntlDateFormatter::GREGORIAN,
            $pattern,
        );

        $formatted = $formatter->format($date);
        if ($formatted === false) {
            throw new \RuntimeException(sprintf('Cannot format date for locale "%s": %s', $this->formatLocale, $formatter->getErrorMessage()));
        }

        return $formatted;
    }
}
