<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\Payment;
use App\Entity\User;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

final class PaymentEmailAmountTest extends KernelTestCase
{
    #[WithEnvironmentVariable('APP_FORMAT_LOCALE', '')]
    public function testPaymentEmailPreservesMajorCurrencyUnits(): void
    {
        $car = (new Car())->setName('Example')->setCurrency('EUR');
        $payment = (new Payment())->setCar($car)->setAmount(1234.56)->setType('cash')
            ->setDate(new \DateTime('2025-12-05'))
            ->setFromUser((new User())->setName('Anna'))->setToUser((new User())->setName('Max'));

        $html = self::getContainer()->get(Environment::class)->render('event/email/payment.added.html.twig', [
            'car' => $car, 'payment' => $payment, 'locale' => 'de', 'recipient_name' => 'Max',
        ]);
        $amount = (new Crawler($html))->filterXPath('//table[@class="data-table"]//tr[1]/td')->text();
        self::assertSame('1,234.56 €', $amount);
    }
}
