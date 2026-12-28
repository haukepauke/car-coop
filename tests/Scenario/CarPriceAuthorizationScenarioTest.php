<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\Expense;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\UserType;

/** Setting what the car's groups pay is for the car's admins, like editing the car or its groups. */
final class CarPriceAuthorizationScenarioTest extends ScenarioTestCase
{
    public function testMemberCannotSetTheCrewPrice(): void
    {
        [$admin, $member, $car, $crew] = $this->carWithMember();

        $values = $this->pricingFormValuesAs($admin, $car);
        $values['car_pricing_form']['fuelPrice'] = '9.99';

        $this->client->loginUser($member);
        $this->client->request('GET', '/admin/car/pricing/'.$car->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/car/pricing/'.$car->getId(), $values);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(0.20, $this->priceOf($crew));
    }

    public function testAdminCanStillSetTheCrewPrice(): void
    {
        [$admin, , $car, $crew] = $this->carWithMember();

        $values = $this->pricingFormValuesAs($admin, $car);
        $values['car_pricing_form']['fuelPrice'] = '2.00';
        $this->client->request('POST', '/admin/car/pricing/'.$car->getId(), $values);
        self::assertResponseRedirects();

        self::assertNotSame(0.20, $this->priceOf($crew));
    }

    public function testMemberCannotAcceptTheSuggestedPrices(): void
    {
        [$admin, $member, $car, $crew] = $this->carWithMember();
        $this->addCostHistory($car, $admin, $member);
        // The page no longer offers members the button, so mint a valid token for the member's own session:
        // a 403 can then only come from the admin check, never from the CSRF check.
        $token = $this->sessionTokenAs($member, 'accept_review_prices_'.$car->getId());
        $this->client->request('POST', '/admin/car/review/accept-prices', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(0.20, $this->priceOf($crew));
    }

    /**
     * The control for the test above: a token minted the same way (sessionTokenAs) is one the CSRF check accepts,
     * so the member's 403 there is the admin check, not a token that never works.
     */
    public function testATokenMintedForTheSessionPassesTheCsrfCheck(): void
    {
        [$admin, $member, $car, $crew] = $this->carWithMember();
        $this->addCostHistory($car, $admin, $member);
        $token = $this->sessionTokenAs($admin, 'accept_review_prices_'.$car->getId());

        $this->client->request('POST', '/admin/car/review/accept-prices', ['_token' => $token]);
        self::assertResponseRedirects('/admin/car/review?car='.$car->getId());

        self::assertNotSame(0.20, $this->priceOf($crew));
    }

    public function testAdminCanStillAcceptTheSuggestedPrices(): void
    {
        [$admin, $member, $car, $crew] = $this->carWithMember();
        $this->addCostHistory($car, $admin, $member);
        $token = $this->acceptTokenAs($admin);

        $this->client->request('POST', '/admin/car/review/accept-prices', ['_token' => $token]);
        self::assertResponseRedirects('/admin/car/review?car='.$car->getId());

        self::assertNotSame(0.20, $this->priceOf($crew));
    }

    /** @return array{User, User, Car, UserType} an admin in Crew (0.20) and a member in a priced group of their own */
    private function carWithMember(): array
    {
        $admin = $this->createUser('admin@test.local');
        [$car, $crew] = $this->createCarMembership($admin);
        $car->setFuelConsumption100(6.0);
        $member = $this->createUser('member@test.local');
        $friends = (new UserType())->setName('Friends')->setPricePerUnit(0.20);
        $car->addUserType($friends);
        $friends->addUser($member);
        $this->em()->persist($friends);
        $this->em()->flush();

        return [$admin, $member, $car, $crew];
    }

    /** 100 km driven by the admin and 100 spent by the member: the real cost is far above 0.20 a km. */
    private function addCostHistory(Car $car, User $admin, User $member): void
    {
        $trip = (new Trip())->setCar($car)->setStartMileage(10000)->setEndMileage(10100)->setType('vacation')
            ->setStartDate(new \DateTime('-10 days'))->setEndDate(new \DateTime('-9 days'))->setCosts(20.0);
        $trip->addUser($admin);
        $expense = (new Expense())->setCar($car)->setUser($member)->setEditor($member)->setName('Fuel')
            ->setType('fuel')->setAmount(100.0)->setDate(new \DateTime('-9 days'));
        $this->em()->persist($trip);
        $this->em()->persist($expense);
        $this->em()->flush();
        $this->em()->clear(); // the app reads the car's trips and expenses back from the database
    }

    private function pricingFormValuesAs(User $admin, Car $car): array
    {
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/car/pricing/'.$car->getId());
        self::assertResponseIsSuccessful();

        return $crawler->filterXPath('//form[.//*[starts-with(@name,"car_pricing_form[")]]')->form()->getPhpValues();
    }

    /** The token of the review page's accept form, as this user sees it (the same session posts next). */
    private function acceptTokenAs(User $user): string
    {
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/admin/car/review');
        $node = $crawler->filterXPath('//form[starts-with(@action,"/admin/car/review/accept-prices")]//input[@name="_token"]');
        self::assertSame(1, $node->count(), 'the review page offers no price suggestion to accept');

        return (string) $node->attr('value');
    }

    private function sessionTokenAs(User $user, string $tokenId): string
    {
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/car/review');
        self::assertResponseIsSuccessful();
        $request = $this->client->getRequest();
        $stack = static::getContainer()->get('request_stack');
        $stack->push($request);
        try {
            $token = static::getContainer()->get('security.csrf.token_manager')->getToken($tokenId)->getValue();
            $request->getSession()->save();
        } finally {
            $stack->pop();
        }

        return $token;
    }

    private function priceOf(UserType $group): float
    {
        $this->em()->clear();

        return $this->em()->getRepository(UserType::class)->find($group->getId())->getPricePerUnit();
    }
}
