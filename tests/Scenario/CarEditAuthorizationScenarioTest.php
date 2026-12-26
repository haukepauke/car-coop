<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\UserType;

/** Editing the car's own data is for the car's admins, like deleting it or adding a blackout period. */
final class CarEditAuthorizationScenarioTest extends ScenarioTestCase
{
    public function testMemberCannotOpenOrSubmitTheCarEditForm(): void
    {
        $admin = $this->createUser('admin@test.local');
        [$car] = $this->createCarMembership($admin);
        $member = $this->createUser('member@test.local');
        $guests = (new UserType())->setName('Guests')->setPricePerUnit(0.3);
        $car->addUserType($guests);
        $guests->addUser($member);
        $this->em()->persist($guests);
        $this->em()->flush();
        $carId = $car->getId();

        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/car/edit');
        self::assertResponseIsSuccessful();
        $values = $crawler->filterXPath('//form[.//*[starts-with(@name,"car_form[")]]')->form()->getPhpValues();
        $values['car_form']['name'] = 'Hijacked';

        $this->client->loginUser($member);
        $this->client->request('GET', '/admin/car/edit');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/car/edit', $values);
        self::assertResponseStatusCodeSame(403);

        $this->em()->clear();
        self::assertSame('Scenario Car', $this->em()->getRepository(Car::class)->find($carId)->getName());
    }

    public function testAdminCanStillEditTheCar(): void
    {
        $admin = $this->createUser('admin@test.local');
        [$car] = $this->createCarMembership($admin);
        $carId = $car->getId();
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/car/edit');
        $values = $crawler->filterXPath('//form[.//*[starts-with(@name,"car_form[")]]')->form()->getPhpValues();
        $values['car_form']['name'] = 'Renamed';
        $this->client->request('POST', '/admin/car/edit', $values);

        $this->em()->clear();
        self::assertSame('Renamed', $this->em()->getRepository(Car::class)->find($carId)->getName());
    }
}
