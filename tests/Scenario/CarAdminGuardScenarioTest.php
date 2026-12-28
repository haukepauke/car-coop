<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\CarBlackout;
use App\Entity\UserType;

/**
 * The admin-only car actions refuse a plain member even when the request is otherwise valid: each refusal is sent
 * with a valid CSRF token for the target, so only the admin check can answer 403. Each test has a control on a car
 * the user does run, so a 403 there would mean the request itself was wrong.
 *
 * Adapted from smol's Oracle probe on car-coop#45 (comment 8138579685), which found these guards unpinned.
 */
final class CarAdminGuardScenarioTest extends ScenarioTestCase
{
    public function testAMemberCannotOpenTheDeleteConfirmation(): void
    {
        $ids = $this->world();

        $this->client->request('GET', '/admin/car/delete?car='.$ids['shared'][0]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/admin/car/delete?car='.$ids['second'][0]);
        self::assertResponseIsSuccessful();
    }

    public function testAMemberWithAValidTokenCannotDeleteTheCar(): void
    {
        $ids = $this->world();
        $tokens = $this->tokens(['car_delete_'.$ids['shared'][0], 'car_delete_'.$ids['second'][0]]);

        $this->client->request('POST', '/admin/car/delete?car='.$ids['shared'][0], ['_token' => $tokens[0], 'car_name' => 'Shared']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/car/delete?car='.$ids['second'][0], ['_token' => $tokens[1], 'car_name' => 'Second']);
        self::assertResponseRedirects();

        $this->em()->clear();
        self::assertNotNull($this->em()->getRepository(Car::class)->find($ids['shared'][0]));
        self::assertNull($this->em()->getRepository(Car::class)->find($ids['second'][0]));
    }

    public function testAMemberWithAValidTokenCannotDeleteABlackout(): void
    {
        $ids = $this->world();
        [$sharedCar, $sharedBlackout] = $ids['shared'];
        [$secondCar, $secondBlackout] = $ids['second'];
        $tokens = $this->tokens(['delete_blackout_'.$sharedBlackout, 'delete_blackout_'.$secondBlackout]);

        $this->client->request('POST', "/admin/car/blackout/delete/$sharedBlackout?car=$sharedCar", ['_token' => $tokens[0]]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', "/admin/car/blackout/delete/$secondBlackout?car=$secondCar", ['_token' => $tokens[1]]);
        self::assertResponseRedirects();

        $this->em()->clear();
        self::assertNotNull($this->em()->getRepository(CarBlackout::class)->find($sharedBlackout));
        self::assertNull($this->em()->getRepository(CarBlackout::class)->find($secondBlackout));
    }

    /** The blackout form carries the car's id: pointing it at a car the user only rides in is refused. */
    public function testTheBlackoutFormCannotTargetACarTheUserDoesNotRun(): void
    {
        $ids = $this->world();

        self::assertSame(403, $this->submitBlackoutFor($ids['own'][0], $ids['shared'][0]));
        self::assertSame(302, $this->submitBlackoutFor($ids['own'][0], $ids['second'][0]));

        $this->em()->clear();
        $repo = $this->em()->getRepository(CarBlackout::class);
        self::assertCount(1, $repo->findBy(['car' => $ids['shared'][0]]), 'no blackout added to the car the user only rides in');
        self::assertCount(2, $repo->findBy(['car' => $ids['second'][0]]));
    }

    /** Accepting the suggested prices takes the token minted for that car: none, another car's, or the old global one fail. */
    public function testAcceptingPricesNeedsTheTokenOfThatCar(): void
    {
        $ids = $this->world();
        [$own, $second] = [$ids['own'][0], $ids['second'][0]];
        [$ownToken, $secondToken, $oldToken] = $this->tokens(['accept_review_prices_'.$own, 'accept_review_prices_'.$second, 'accept_review_prices']);

        foreach (['no token' => [], 'another car\'s token' => ['_token' => $secondToken], 'the old global token' => ['_token' => $oldToken]] as $case => $data) {
            $this->client->request('POST', '/admin/car/review/accept-prices?car='.$own, $data);
            self::assertResponseStatusCodeSame(403, $case);
        }
        $this->client->request('POST', '/admin/car/review/accept-prices?car='.$own, ['_token' => $ownToken]);
        self::assertResponseRedirects('/admin/car/review?car='.$own);
    }

    /**
     * The actor is admin of "Own" and "Second" and a plain member of "Shared"; every car has one blackout.
     *
     * @return array<string, array{int, int}> per car: [car id, blackout id]
     */
    private function world(): array
    {
        $actor = $this->createUser('guard-actor@test.local');
        [$own] = $this->createCarMembership($actor, 'Own');
        [$second] = $this->createCarMembership($actor, 'Second');
        [$shared] = $this->createCarMembership($this->createUser('guard-owner@test.local'), 'Shared');
        $members = (new UserType())->setName('Members')->setPricePerUnit(0.3)->setAdmin(false);
        $shared->addUserType($members);
        $members->addUser($actor);
        $this->em()->persist($members);

        $ids = [];
        foreach (['own' => $own, 'second' => $second, 'shared' => $shared] as $key => $car) {
            $blackout = (new CarBlackout())->setCar($car)
                ->setStartDate(new \DateTimeImmutable('+5 days'))->setEndDate(new \DateTimeImmutable('+6 days'));
            $this->em()->persist($blackout);
            $this->em()->flush();
            $ids[$key] = [$car->getId(), $blackout->getId()];
        }

        $this->client->loginUser($actor);
        $this->client->request('POST', '/admin/car/activate/'.$ids['own'][0]);
        self::assertResponseStatusCodeSame(204);

        return $ids;
    }

    /** Valid CSRF tokens for the actor's own session, in the order asked. @return string[] */
    private function tokens(array $tokenIds): array
    {
        $this->client->request('GET', '/admin/car/review');
        $request = $this->client->getRequest();
        $stack = static::getContainer()->get('request_stack');
        $stack->push($request);
        try {
            $manager = static::getContainer()->get('security.csrf.token_manager');
            $tokens = array_map(static fn (string $id) => $manager->getToken($id)->getValue(), $tokenIds);
            $request->getSession()->save();
        } finally {
            $stack->pop();
        }

        return $tokens;
    }

    /** Submits the blackout form opened for one car with its carId pointed at another; returns the status. */
    private function submitBlackoutFor(int $pageCar, int $targetCar): int
    {
        $form = $this->client->request('GET', '/admin/car/blackout?car='.$pageCar)
            ->filterXPath('//form[.//input[@name="car_blackout_form[carId]"]]')->form();
        $form['car_blackout_form[carId]'] = (string) $targetCar;
        $form['car_blackout_form[startDate]'] = (new \DateTimeImmutable('+9 days'))->format('Y-m-d');
        $form['car_blackout_form[endDate]'] = (new \DateTimeImmutable('+10 days'))->format('Y-m-d');
        $this->client->submit($form);

        return $this->client->getResponse()->getStatusCode();
    }
}
