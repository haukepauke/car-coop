<?php

namespace App\Tests\Unit\Twig;

use App\Service\LocaleFormatter;
use App\Twig\LocaleFormatExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader;

class LocaleFormatExtensionTest extends TestCase
{
    private function render(?string $formatLocale, string $template, array $context = []): string
    {
        $twig = new Environment(new ArrayLoader(['t' => $template]), ['strict_variables' => true]);
        $twig->getExtension(CoreExtension::class)->setTimezone('Europe/Berlin');
        $twig->addExtension(new LocaleFormatExtension(new LocaleFormatter($formatLocale)));

        return $twig->render('t', $context);
    }

    private function context(): array
    {
        return [
            // 23:30 UTC is already the next day in Europe/Berlin: the filters must convert like |date does.
            'd'      => new \DateTimeImmutable('2026-12-05 23:30:00', new \DateTimeZone('UTC')),
            'amount' => 1234.56,
            'int'    => 1234,
            'sym'    => '€',
        ];
    }

    public function testDefaultOutputIsByteIdenticalToTheOldTemplates(): void
    {
        $pairs = [
            "{{ d|date('d.m.Y') }}"                               => '{{ d|app_date }}',
            "{{ '2026-01-31'|date('d.m.Y') }}"                    => "{{ '2026-01-31'|app_date }}",
            "{{ amount|number_format(2, '.', ',') }} {{ sym }}"   => "{{ amount|app_money('EUR') }}",
            '{{ amount|number_format(2) }} {{ sym }}'             => "{{ amount|app_money('EUR') }}",
            "{{ amount|number_format(3, '.', ',') }} {{ sym }}"   => "{{ amount|app_money('EUR', 3) }}",
            '{{ int }} {{ sym }}'                                 => "{{ int|app_money('EUR', null) }}",
        ];

        foreach ($pairs as $old => $new) {
            $this->assertSame(
                $this->render(null, $old, $this->context()),
                $this->render(null, $new, $this->context()),
                "$new must render like $old",
            );
        }

        $this->assertSame('06.12.2026', $this->render(null, '{{ d|app_date }}', $this->context()));
        $this->assertSame('1,234.56 €', $this->render(null, "{{ amount|app_money('EUR') }}", $this->context()));
        $this->assertSame('de', $this->render(null, "{{ format_locale('de') }}"));
    }

    public function testEnUsDatesAndMoney(): void
    {
        $this->assertSame('12/06/2026', $this->render('en_US', '{{ d|app_date }}', $this->context()));
        $this->assertSame('$1,234.56', $this->render('en_US', "{{ amount|app_money('USD') }}", $this->context()));
        $this->assertSame('$1,234', $this->render('en_US', "{{ int|app_money('USD', null) }}", $this->context()));
        $this->assertSame('en_US', $this->render('en_US', "{{ format_locale('de') }}"));
    }
}
