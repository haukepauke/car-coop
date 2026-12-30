<?php

namespace App\Tests\Api;

use App\Entity\Car;
use App\Entity\CarBlackout;

class CarTest extends ApiTestCase
{
    public function testGetCollectionReturns200(): void
    {
        $response = static::authClient()->request('GET', '/api/cars');

        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        $this->assertArrayHasKey('member', $data);
        $this->assertGreaterThanOrEqual(1, count($data['member']));
    }

    public function testGetCollectionContainsOwnCar(): void
    {
        $response = static::authClient()->request('GET', '/api/cars');
        $data = $response->toArray();

        $ids = array_column($data['member'], 'id');
        $this->assertContains(static::$carId, $ids);
        $car = $data['member'][array_search(static::$carId, $ids, true)];
        self::assertContains($car['avatar'], Car::AVATARS);
    }

    public function testAndroidReceivesTheSelectedCarArtwork(): void
    {
        $client = static::authClient();
        $options = ['headers' => ['Accept' => 'application/json']];
        $car = static::em()->find(Car::class, static::$carId);
        $car->setProfilePicturePath('test-van.jpg');
        static::em()->flush();

        $uploaded = $client->request('GET', static::carIri(), $options)->toArray();
        self::assertSame('test-van.jpg', $uploaded['profilePicturePath']);
        self::assertNull($uploaded['avatar'] ?? null);

        $car = static::em()->find(Car::class, static::$carId);
        $car->selectAvatar('cargo-bike');
        static::em()->flush();

        $cars = $client->request('GET', '/api/cars?page=1', $options)->toArray();
        $selected = array_column($cars, null, 'id')[static::$carId];
        self::assertSame('cargo-bike', $selected['avatar']);
        self::assertNull($selected['profilePicturePath'] ?? null);
    }

    public function testCarCalendarIncludesOnlyItsOwnBlackouts(): void
    {
        $client = static::authClient();
        $em = static::em();
        foreach ([static::$carId, static::$otherCarId] as $id) {
            $period = (new CarBlackout())
                ->setCar($em->find(Car::class, $id))
                ->setStartDate(new \DateTime('2027-01-31'))
                ->setEndDate(new \DateTime('2027-02-01'))
                ->setReason('Service');
            $em->persist($period);
        }
        $em->flush();
        $em->clear();

        $car = $client->request('GET', static::carIri(), [
            'headers' => ['Accept' => 'application/json'],
        ])->toArray();
        self::assertSame([[
            'startDate' => '2027-01-31',
            'endDate' => '2027-02-01',
            'reason' => 'Service',
        ]], $car['calendarBlackouts']);
    }

    public function testGetItemReturns200(): void
    {
        $response = static::authClient()->request('GET', static::carIri());

        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        $this->assertSame(static::$carId, $data['id']);
        $this->assertArrayHasKey('name', $data);
        self::assertStringNotContainsString('lastActiv', $response->getContent());
    }

    public function testGetCollectionUnauthenticatedReturns401(): void
    {
        static::createClient()->request('GET', '/api/cars');
        $this->assertResponseStatusCodeSame(401);
    }

    public function testGetItemUnauthenticatedReturns401(): void
    {
        static::createClient()->request('GET', static::carIri());
        $this->assertResponseStatusCodeSame(401);
    }
}
