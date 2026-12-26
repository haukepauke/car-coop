<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;
use App\Entity\Car;
use App\Entity\CarBlackout;
use App\Entity\User;
use App\Entity\UserType;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;

final class CarBlackoutScenarioTest extends ScenarioTestCase
{
    private const PASSWORD = 'ScenarioPass123!';

    /** @return array{0: User, 1: User, 2: Car} owner (admin), member (not admin), the car */
    private function carWithMember(): array
    {
        $owner = $this->createUser('owner@test.local', name: 'Owner');
        [$car] = $this->createCarMembership($owner);
        $member = $this->createUser('member@test.local', name: 'Member');
        $group = new UserType();
        $car->addUserType($group);
        $group->setName('Friends');
        $group->setPricePerUnit(0.30);
        $group->setAdmin(false);
        $group->addUser($member);
        $this->em()->persist($group);
        $this->em()->flush();

        return [$owner, $member, $car];
    }

    private function blackout(Car $car, string $from, string $to, ?string $reason = null): CarBlackout
    {
        $b = new CarBlackout();
        $b->setCar($car);
        $b->setStartDate(new \DateTime($from));
        $b->setEndDate(new \DateTime($to));
        $b->setReason($reason);
        $this->em()->persist($b);
        $this->em()->flush();

        return $b;
    }

    private function submitBooking(string $email, string $from, string $to): void
    {
        $this->loginThroughForm($email, self::PASSWORD);
        $this->followRedirectChain();
        $user = $this->reloadUser($email);
        $crawler = $this->client->request('GET', '/admin/booking/new');
        $form = $crawler->filterXPath('//form')->form([
            'booking_form[startDate]' => (new \DateTimeImmutable($from))->format('Y-m-d\TH:i'),
            'booking_form[endDate]' => (new \DateTimeImmutable($to))->format('Y-m-d\TH:i'),
            'booking_form[title]' => 'Blackout test',
            'booking_form[status]' => 'fixed',
            'booking_form[user]' => (string) $user->getId(),
        ]);
        $this->client->submit($form);
    }

    public function testMemberCannotBookInsideABlackoutAndSeesTheReason(): void
    {
        [, , $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days', 'Owner away');

        $this->submitBooking('member@test.local', '+22 days 10:00', '+22 days 12:00');

        self::assertSame(0, $this->em()->getRepository(Booking::class)->count([]));
        self::assertStringContainsString('not available then: Owner away', (string) $this->client->getResponse()->getContent());
    }

    public function testMemberCanBookOutsideTheBlackout(): void
    {
        [, , $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days');

        $this->submitBooking('member@test.local', '+30 days 10:00', '+30 days 12:00');

        self::assertSame(1, $this->em()->getRepository(Booking::class)->count([]));
    }

    public function testAdminMayBookThroughABlackout(): void
    {
        [, , $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days', 'Owner away');

        $this->submitBooking('owner@test.local', '+22 days 10:00', '+22 days 12:00');

        self::assertSame(1, $this->em()->getRepository(Booking::class)->count([]));
    }

    public function testOnlyAdminsManageBlackoutsAndOnlyOfTheirOwnCar(): void
    {
        [$owner, $member, $car] = $this->carWithMember();
        $blackout = $this->blackout($car, '+20 days', '+25 days');

        // a member gets neither the page nor the delete
        $this->client->loginUser($member);
        $this->client->request('GET', '/admin/car/blackout');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/car/blackout/delete/'.$blackout->getId(), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);

        // an admin of ANOTHER car cannot delete this car's blackout
        $stranger = $this->createUser('stranger@test.local', name: 'Stranger');
        $this->createCarMembership($stranger, 'Other Car');
        $this->client->loginUser($stranger);
        $crawler = $this->client->request('GET', '/admin/car/blackout');
        self::assertResponseIsSuccessful();
        $this->client->request('POST', '/admin/car/blackout/delete/'.$blackout->getId(), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);

        // the owner needs the CSRF token
        $this->client->loginUser($owner);
        $this->client->request('POST', '/admin/car/blackout/delete/'.$blackout->getId(), ['_token' => 'wrong']);
        self::assertResponseStatusCodeSame(403);
        $this->em()->clear();
        self::assertSame(1, $this->em()->getRepository(CarBlackout::class)->count([]));
    }

    public function testAdminAddsAndRemovesABlackoutThroughThePage(): void
    {
        [$owner, , $car] = $this->carWithMember();
        $this->client->loginUser($owner);

        $crawler = $this->client->request('GET', '/admin/car/blackout');
        self::assertResponseIsSuccessful();
        $form = $crawler->filterXPath('//form[.//input[@name="car_blackout_form[startDate]"]]')->form([
            'car_blackout_form[startDate]' => (new \DateTimeImmutable('+10 days'))->format('Y-m-d'),
            'car_blackout_form[endDate]' => (new \DateTimeImmutable('+12 days'))->format('Y-m-d'),
            'car_blackout_form[reason]' => 'Winter tyres',
        ]);
        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/car/blackout');

        $this->em()->clear();
        $saved = $this->em()->getRepository(CarBlackout::class)->findAll();
        self::assertCount(1, $saved);
        self::assertSame('Winter tyres', $saved[0]->getReason());
        self::assertSame('23:59:59', $saved[0]->getEndDate()->format('H:i:s'), 'the last day is blocked as a whole');

        $crawler = $this->client->followRedirect();
        $delete = $crawler->filterXPath('//form[contains(@action, "/admin/car/blackout/delete/")]')->form();
        $this->client->submit($delete);
        $this->assertResponseRedirects('/admin/car/blackout');
        $this->em()->clear();
        self::assertSame(0, $this->em()->getRepository(CarBlackout::class)->count([]));
    }

    public function testEndBeforeStartIsRefused(): void
    {
        [$owner] = $this->carWithMember();
        $this->client->loginUser($owner);
        $crawler = $this->client->request('GET', '/admin/car/blackout');
        $form = $crawler->filterXPath('//form[.//input[@name="car_blackout_form[startDate]"]]')->form([
            'car_blackout_form[startDate]' => (new \DateTimeImmutable('+12 days'))->format('Y-m-d'),
            'car_blackout_form[endDate]' => (new \DateTimeImmutable('+10 days'))->format('Y-m-d'),
        ]);
        $this->client->submit($form);

        $this->assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em()->getRepository(CarBlackout::class)->count([]));
    }

    #[WithEnvironmentVariable('MESSENGER_TRANSPORT_DSN', 'in-memory://')]
    public function testCalDavCreateIntoABlackoutIsForbiddenForMembersOnly(): void
    {
        [, , $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days');
        $day = (new \DateTimeImmutable('+22 days'))->format('Ymd');
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:blackout-test\r\nDTSTAMP:{$day}T080000Z\r\nDTSTART:{$day}T100000Z\r\nDTEND:{$day}T120000Z\r\nSUMMARY:Sneaky\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        foreach (['member@test.local' => 403, 'owner@test.local' => 201] as $email => $expected) {
            $path = '/caldav/calendars/'.rawurlencode($email).'/car-'.$car->getId().'/new-'.md5($email).'.ics';
            $headers = ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode($email.':'.self::PASSWORD)];
            $this->client->request('PUT', $path, [], [], $headers + ['CONTENT_TYPE' => 'text/calendar'], $ics);
            self::assertResponseStatusCodeSame($expected, $email);
        }
    }
}
