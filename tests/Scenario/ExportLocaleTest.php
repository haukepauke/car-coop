<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\Payment;
use App\Entity\User;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

final class ExportLocaleTest extends KernelTestCase
{
    #[WithEnvironmentVariable('APP_FORMAT_LOCALE', 'de_DE')]
    public function testGermanPaymentSummaryRowAndTotalAgree(): void
    {
        $car = (new Car())->setName('Example')->setCurrency('EUR')->setMileage(100)->setMilageUnit('km');
        $payment = (new Payment())->setCar($car)->setAmount(1234.56)->setType('cash')
            ->setDate(new \DateTime('2025-12-05'))
            ->setFromUser((new User())->setName('Anna'))->setToUser((new User())->setName('Max'));

        $html = self::getContainer()->get(Environment::class)->render('admin/car/export.pdf.html.twig', [
            'car' => $car, 'payments' => [$payment], 'totalPayments' => $payment->getAmount(),
            'expenses' => [], 'trips' => [], 'bookings' => [], 'exportDate' => '06.12.2025',
            'totalExpenses' => 0, 'totalDistance' => 0, 'distanceTravelled' => 0,
            'moneySpent' => 0, 'moneySpentFuel' => 0, 'calculatedCostsPerUnit' => 0,
        ]);
        $page = new Crawler(str_replace(["\u{00A0}", "\u{202F}"], ' ', $html));
        self::assertStringContainsString('1.234,56 €', $page->text());
        $column = '//table[.//td[normalize-space(.)="Anna"]]//tr/td[last()]';
        self::assertSame(['1.234,56', '1.234,56'], $page->filterXPath($column)->extract(['_text']));
    }
}
