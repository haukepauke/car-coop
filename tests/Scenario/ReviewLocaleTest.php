<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\User;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

final class ReviewLocaleTest extends KernelTestCase
{
    #[WithEnvironmentVariable('APP_FORMAT_LOCALE', 'de_DE')]
    public function testRateExplanationsUseTheCarCurrencyInEveryLanguage(): void
    {
        $container = self::getContainer();
        $user = (new User())->setLocale('en');
        $container->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        $template = $container->get(Environment::class)->load('admin/car/review.html.twig');
        $car = (new Car())->setCurrency('GBP')->setMilageUnit('km');

        foreach (['de', 'en', 'es', 'fr', 'nl', 'pl'] as $language) {
            $container->get('translator')->setLocale($language);
            foreach (['increase' => 12.5, 'decrease' => -12.5] as $direction => $percent) {
                $html = $template->renderBlock('content_body', [
                    'car' => $car,
                    'userBalances' => [],
                    'paymentProposals' => [],
                    'totalBalance' => 0,
                    'activeUserTypes' => [],
                    'actualCostPerUnit' => 0.3125,
                    'priceAdjustment' => [
                        'direction' => $direction,
                        'crewUserType' => ['name' => 'Crew'],
                        'crewCurrent' => 0.40,
                        'crewSuggested' => $percent > 0 ? 0.45 : 0.35,
                        'adjustmentPercent' => $percent,
                        'regularBalanceTotal' => 1.25,
                    ],
                ]);
                $text = preg_replace('/\s+/u', ' ', strip_tags($html));
                self::assertStringContainsString('0,313 £/km', $text, $language);
                self::assertStringContainsString('0,40 £/km', $text, $language);
                self::assertStringContainsString($percent > 0 ? '0,45 £/km' : '0,35 £/km', $text, $language);
                self::assertStringContainsString('12,5%)', $text, $language);
                self::assertStringNotContainsString('€', $text, $language);
            }
        }
    }
}
