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

    public function testAccountWithoutACarCannotOpenOrSubmitTheEditForm(): void
    {
        $user = $this->createUser('no-car@test.local');
        $this->client->loginUser($user);
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/admin/car/edit');
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('GET', '/admin/car/show');
        self::assertResponseRedirects('/admin/car/new');
    }

    public function testEditIsBoundToTheSelectedCarEvenAfterSwitchingTabs(): void
    {
        $admin = $this->createUser('multi@test.local');
        [$first] = $this->createCarMembership($admin, 'First');
        [$second] = $this->createCarMembership($admin, 'Second');
        $this->client->loginUser($admin);
        $this->client->request('POST', '/admin/car/activate/'.$first->getId());

        $page = $this->client->request('GET', '/admin/car');
        $url = '/admin/car/edit?car='.$second->getId();
        $link = $page->filterXPath('//tbody//a[@href="'.$url.'"]')->link();
        $page = $this->client->click($link);
        $form = $page->filterXPath('//form[@name="car_form"]')->form();
        self::assertSame('Second', $form['car_form[name]']->getValue());
        self::assertStringEndsWith($url, $form->getUri());
        $form['car_form[name]'] = 'Updated';
        $this->client->request('POST', '/admin/car/activate/'.$first->getId());
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/car/show');
        $this->em()->clear();
        self::assertSame('First', $this->em()->find(Car::class, $first->getId())->getName());
        self::assertSame('Updated', $this->em()->find(Car::class, $second->getId())->getName());

        $this->client->request('GET', '/admin/car/edit?car=999999');
        self::assertResponseStatusCodeSame(403);
    }

    public function testMenuAndPricingFollowTheRoleForEachCar(): void
    {
        $actor = $this->createUser('mixed@test.local');
        [$own] = $this->createCarMembership($actor, 'Own');
        [$shared, $crew] = $this->createCarMembership($this->createUser('owner@test.local'), 'Shared');
        $group = (new UserType())->setName('Members')->setPricePerUnit(0.3)->setAdmin(false);
        $shared->addUserType($group);
        $group->addUser($actor);
        $this->em()->persist($group);
        $this->em()->flush();
        $this->client->loginUser($actor);
        $ownId = $own->getId();
        $sharedId = $shared->getId();

        $this->client->request('POST', '/admin/car/activate/'.$sharedId);
        $page = $this->client->request('GET', '/admin/car');
        self::assertCount(0, $page->filterXPath('//nav//a[contains(@href,"/admin/car/edit")]'));
        self::assertCount(1, $page->filterXPath('//tbody//a[@href="/admin/car/edit?car='.$ownId.'"]'));
        self::assertCount(0, $page->filterXPath('//tbody//a[@href="/admin/car/edit?car='.$sharedId.'"]'));
        $this->client->request('GET', '/admin/car/edit?car='.$ownId);
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/admin/car/activate/'.$ownId);
        $page = $this->client->request('GET', '/admin/car/show');
        self::assertCount(1, $page->filterXPath('//nav//a[@href="/admin/car/edit?car='.$ownId.'"]'));
        self::assertCount(0, $page->filterXPath('//button[@data-car-id="'.$sharedId.'"][@data-edit-url]'));
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/admin/car/edit?car='.$sharedId);
            self::assertResponseStatusCodeSame(403);
            $this->client->request($method, '/admin/car/pricing/'.$sharedId);
            self::assertResponseStatusCodeSame(403);
        }

        $this->client->request('GET', '/admin/car/review?car='.$sharedId);
        self::assertResponseIsSuccessful();
        $this->client->request('POST', '/admin/car/review/accept-prices?car='.$sharedId);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0.2, $this->em()->find(UserType::class, $crew->getId())->getPricePerUnit());
    }
}
