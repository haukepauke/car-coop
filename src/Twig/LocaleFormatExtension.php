<?php

namespace App\Twig;

use App\Service\LocaleFormatter;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Extension\CoreExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Twig access to LocaleFormatter:
 *
 *   {{ trip.startDate|app_date }}                  d.m.Y, or the format locale's short date
 *   {{ amount|app_money(car.currency) }}           "1,234.56 €", or e.g. "$1,234.56"
 *   {{ x|app_money(c, fallbackLocale=app.user.locale) }}
 *
 * Dates go through Twig's own date conversion first, so the timezone handling is the same
 * as the |date filter these replace.
 */
class LocaleFormatExtension extends AbstractExtension
{
    public function __construct(private readonly LocaleFormatter $formatter)
    {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('app_date', $this->formatDate(...), ['needs_environment' => true]),
            new TwigFilter('app_decimal', $this->formatter->formatDecimal(...)),
            new TwigFilter('app_money', $this->formatter->formatMoney(...)),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('format_locale', $this->formatter->resolveLocale(...)),
        ];
    }

    public function formatDate(Environment $env, \DateTimeInterface|string|null $date): string
    {
        $core = $env->getExtension(CoreExtension::class);

        if ($this->formatter->getFormatLocale() === null) {
            return $core->formatDate($date, LocaleFormatter::LEGACY_DATE_FORMAT);
        }

        return $this->formatter->formatDate($core->convertDate($date));
    }
}
