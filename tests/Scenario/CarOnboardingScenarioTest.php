<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\UserType;

final class CarOnboardingScenarioTest extends ScenarioTestCase
{
    public function testVerifiedUserCanCreateFirstCarAndContinueToPricingStep(): void
    {
        $user = $this->createUser('first-car-owner@test.local', name: 'First Car Owner');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/admin/car/new');
        self::assertCount(count(Car::AVATARS), $crawler->filterXPath('//input[@name="car_form[avatar]"]'));
        $suggestion = $crawler->filterXPath('//input[@name="car_form[avatar]" and @checked]')->attr('value');
        self::assertContains($suggestion, Car::AVATARS);

        $form = $crawler->filterXPath('//form')->form([
            'car_form[name]' => 'Roadrunner',
            'car_form[licensePlate]' => 'B-CC-123',
            'car_form[mileage]' => 120000,
            'car_form[milageUnit]' => 'km',
            'car_form[currency]' => 'EUR',
            'car_form[make]' => 'Kombi',
            'car_form[vendor]' => 'Coop Autos',
            'car_form[fuelType]' => 'hybrid',
        ]);

        $this->client->submit($form);
        self::assertTrue($this->client->getResponse()->isRedirect());
        self::assertStringContainsString('/admin/car/pricing/', (string) $this->client->getResponse()->headers->get('Location'));

        $crawler = $this->client->followRedirect();
        $pricingForm = $crawler->filterXPath('//form')->form([
            'car_pricing_form[fuelPrice]' => 1.899,
            'car_pricing_form[fuelConsumption100]' => 6.5,
        ]);

        $this->client->submit($pricingForm);
        $this->assertResponseRedirects('/admin/user/invite/onboarding');

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        self::assertSame('/admin/user/invite/onboarding', $this->client->getRequest()->getPathInfo());

        /** @var Car|null $car */
        $car = $this->em()->getRepository(Car::class)->findOneBy(['name' => 'Roadrunner']);
        self::assertNotNull($car);
        self::assertSame($suggestion, $car->getAvatar());
        self::assertTrue($car->hasUser($this->reloadUser('first-car-owner@test.local')));

        /** @var UserType|null $crew */
        $crew = $this->em()->getRepository(UserType::class)->findOneBy(['car' => $car, 'name' => 'Crew']);
        self::assertNotNull($crew);
        self::assertSame(0.22, $crew->getPricePerUnit());
        self::assertTrue($crew->isAdmin());
        $retired = $this->em()->getRepository(UserType::class)->findOneBy(['car' => $car, 'active' => false]);
        self::assertNotNull($retired);
        self::assertFalse($retired->isAdmin());
    }

    public function testCarUploadOnCreationCanBeReplacedWithVehicleIcon(): void
    {
        $user = $this->createUser('vehicle-owner@test.local');
        $this->createCarMembership($user);
        $this->client->loginUser($user);

        $page = $this->client->request('GET', '/admin/car/new');
        $form = $page->filterXPath('//form[@name="car_form"]')->form([
            'car_form[name]' => 'Van',
            'car_form[mileage]' => 123,
            'car_form[milageUnit]' => 'km',
            'car_form[currency]' => 'EUR',
        ]);
        $form['car_form[picture]']->upload(dirname(__DIR__, 2).'/assets/static/paper/tuktuk.png');
        $this->client->submit($form);
        self::assertResponseRedirects();

        $car = $this->em()->getRepository(Car::class)->findOneBy(['name' => 'Van']);
        self::assertNotNull($car);
        self::assertNull($car->getAvatar());
        $filename = $car->getProfilePicturePath();
        self::assertNotNull($filename);
        $path = static::getContainer()->getParameter('car_picture_directory').'/cars/'.$filename;
        self::assertFileExists($path);

        try {
            $id = $car->getId();
            $this->client->request('POST', '/admin/car/activate/'.$id);
            self::assertResponseStatusCodeSame(204);
            $page = $this->client->request('GET', '/admin/car/edit');
            self::assertCount(0, $page->filterXPath('//input[@name="car_form[avatar]" and @checked]'));
            $form = $page->filterXPath('//form[@name="car_form"]')->form(['car_form[avatar]' => 'camper']);
            $this->client->submit($form);
            self::assertResponseRedirects('/admin/car/show');
            $page = $this->client->followRedirect();
            $saved = $this->em()->find(Car::class, $id);
            self::assertSame('camper', $saved->getAvatar());
            self::assertNull($saved->getProfilePicturePath());
            self::assertStringContainsString('avatar-camper', $page->filterXPath('//*[@id="navbar-brand-img"]')->attr('src'));
        } finally {
            unlink($path);
        }
    }
}
