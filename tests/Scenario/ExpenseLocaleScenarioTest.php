<?php

namespace App\Tests\Scenario;

use App\Entity\Expense;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;

final class ExpenseLocaleScenarioTest extends ScenarioTestCase
{
    #[WithEnvironmentVariable('APP_FORMAT_LOCALE', 'de_DE')]
    public function testGermanExpenses(): void
    {
        $this->assertExpenseList('de', 'EUR', 'Ausgaben', '05.12.2025', '12.234,56 €', '12.235,56 €');
    }

    #[WithEnvironmentVariable('APP_FORMAT_LOCALE', 'pl_PL')]
    public function testPolishExpensesUseZlotyForBothTotals(): void
    {
        $this->assertExpenseList('pl', 'PLN', 'Wydatki', '05.12.2025', '12 234,56 zł', '12 235,56 zł');
    }

    #[WithEnvironmentVariable('APP_FORMAT_LOCALE', '')]
    public function testDefaultKeepsUserCurrencyFormattingAndLegacyDate(): void
    {
        $this->assertExpenseList('de', 'GBP', 'Ausgaben', '05.12.2025', '12.234,56 £', '12.235,56 £');
    }

    #[WithEnvironmentVariable('APP_FORMAT_LOCALE', 'en_US')]
    public function testUsFormattingPreservesGermanLanguageAndEuroCurrency(): void
    {
        $this->assertExpenseList('de', 'EUR', 'Ausgaben', '12/05/2025', '€12,234.56', '€12,235.56');
    }

    private function assertExpenseList(
        string $language,
        string $currency,
        string $heading,
        string $date,
        string $amount,
        string $total,
    ): void {
        $user = $this->createUser('driver@test.local', locale: $language);
        [$car] = $this->createCarMembership($user);
        $car->setCurrency($currency);
        foreach (['Parking' => 12234.56, 'Toll' => 1.00] as $name => $value) {
            $expense = (new Expense())->setCar($car)->setUser($user)->setEditor($user)
                ->setName($name)->setType('other')->setDate(new \DateTime('2025-12-05'))->setAmount($value);
            $this->em()->persist($expense);
        }
        $this->em()->flush();
        $this->loginThroughForm('driver@test.local', 'ScenarioPass123!', $language);
        $page = $this->client->request('GET', '/admin/expense/list');
        self::assertResponseIsSuccessful();
        self::assertSame($heading, $page->filterXPath('//div[contains(@class, "page-header")]/h1')->text());

        $row = '//tbody/tr[td[normalize-space(.)="Parking"]]';
        self::assertSame($date, $page->filterXPath($row . '/td[2]')->text());
        self::assertSame($amount, self::normalizeSpaces($page->filterXPath($row . '/td[5]')->text()));
        foreach (['//tfoot/tr/td[2]', '//div[@class="mobile-table-total__value"]'] as $selector) {
            self::assertSame($total, self::normalizeSpaces($page->filterXPath($selector)->text()), $selector);
        }
    }

    private static function normalizeSpaces(string $text): string
    {
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
    }
}
