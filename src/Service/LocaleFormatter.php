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

    /** @var array<string, \NumberFormatter> */
    private array $numberFormatters = [];

    public function __construct(
        #[Autowire('%app.format_locale%')] ?string $formatLocale = null,
    ) {
        $formatLocale = trim($formatLocale ?? '');
        if ($formatLocale !== '' && !in_array(\Locale::canonicalize($formatLocale), \ResourceBundle::getLocales(''), true)) {
            throw new \InvalidArgumentException(sprintf('Unsupported APP_FORMAT_LOCALE "%s". Use an installed ICU locale such as de_DE.', $formatLocale));
        }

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
     * Pass the user's locale on pages that historically used Twig's format_currency.
     * Other callers keep their legacy number and symbol when no override is set.
     */
    public function formatMoney(
        int|float|string|null $amount,
        string $currency,
        ?int $decimals = 2,
        ?string $fallbackLocale = null,
    ): string {
        $amount ??= 0;
        $locale = $this->resolveLocale($fallbackLocale);
        if ($locale === null) {
            $number = $decimals === null ? (string) $amount : $this->formatDecimal($amount, $decimals);

            return $number . ' ' . CurrencyService::getSymbol($currency);
        }

        $decimals ??= is_int($amount) ? 0 : 2;
        $formatter = $this->numberFormatter($locale, \NumberFormatter::CURRENCY, $decimals);
        $formatted = $formatter->formatCurrency((float) $amount, $currency);
        if ($formatted === false) {
            throw new \RuntimeException($formatter->getErrorMessage());
        }

        return $formatted;
    }

    public function formatDecimal(int|float|string|null $amount, int $decimals = 2): string
    {
        if ($this->formatLocale === null) {
            return number_format((float) $amount, $decimals, '.', ',');
        }

        $formatter = $this->numberFormatter($this->formatLocale, \NumberFormatter::DECIMAL, $decimals);
        $formatted = $formatter->format((float) $amount);
        if ($formatted === false) {
            throw new \RuntimeException($formatter->getErrorMessage());
        }

        return $formatted;
    }

    private function numberFormatter(string $locale, int $style, int $decimals): \NumberFormatter
    {
        $key = "$locale:$style:$decimals";
        if (!isset($this->numberFormatters[$key])) {
            $formatter = new \NumberFormatter($locale, $style);
            $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);
            // Without an override, user-localized amounts retain ICU's default rounding.
            if ($this->formatLocale !== null) {
                $formatter->setAttribute(\NumberFormatter::ROUNDING_MODE, \NumberFormatter::ROUND_HALFUP);
            }
            $this->numberFormatters[$key] = $formatter;
        }

        return $this->numberFormatters[$key];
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
