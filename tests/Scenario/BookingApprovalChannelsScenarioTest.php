<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;
use App\Entity\Car;
use App\Entity\User;
use App\Entity\UserType;

/** Owner approval through the other doors: CalDAV and the calendar feed (the web form is in BookingApprovalScenarioTest). */
final class BookingApprovalChannelsScenarioTest extends ScenarioTestCase
{
    private const PASSWORD = 'ScenarioPass123!';

    /** @return array{0: User, 1: User, 2: Car} */
    private function approvalCar(): array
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
        $car->setBookingApproval(true);
        $this->em()->flush();

        return [$owner, $member, $car];
    }

    private function booking(Car $car, User $user, string $status, string $from, string $to): Booking
    {
        $b = new Booking();
        $b->setCar($car);
        $b->setUser($user);
        $b->setEditor($user);
        $b->setStatus($status);
        $b->setTitle('Existing');
        $b->setStartDate(new \DateTime($from));
        $b->setEndDate(new \DateTime($to));
        $this->em()->persist($b);
        $this->em()->flush();

        return $b;
    }

    private function calDavPut(string $email, Car $car, string $uri, string $from, string $to): int
    {
        $d1 = (new \DateTimeImmutable($from))->format('Ymd');
        $d2 = (new \DateTimeImmutable($to))->format('Ymd');
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:{$uri}\r\nDTSTAMP:20270101T080000Z\r\nDTSTART;VALUE=DATE:{$d1}\r\nDTEND;VALUE=DATE:{$d2}\r\nSUMMARY:Test\r\nSTATUS:CONFIRMED\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $path = '/caldav/calendars/'.rawurlencode($email).'/car-'.$car->getId().'/'.$uri.'.ics';
        $headers = ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode($email.':'.self::PASSWORD)];
        $this->client->request('PUT', $path, [], [], $headers + ['CONTENT_TYPE' => 'text/calendar'], $ics);

        return $this->client->getResponse()->getStatusCode();
    }

    public function testCalDavMemberBookingBecomesARequestEvenIfTheClientSaysConfirmed(): void
    {
        [, , $car] = $this->approvalCar();

        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'mine', '+30 days', '+31 days'));
        $this->em()->clear();
        self::assertSame('requested', $this->em()->getRepository(Booking::class)->findOneBy([])->getStatus());
    }

    public function testCalDavAdminBookingIsApprovedAtOnce(): void
    {
        [, , $car] = $this->approvalCar();

        self::assertSame(201, $this->calDavPut('owner@test.local', $car, 'owners', '+30 days', '+31 days'));
        $this->em()->clear();
        self::assertSame('fixed', $this->em()->getRepository(Booking::class)->findOneBy([])->getStatus());
    }

    public function testCalDavSecondRequestOnTheSameSlotIsRefused(): void
    {
        [$owner, , $car] = $this->approvalCar();
        $this->booking($car, $owner, 'requested', '+30 days 00:00:00', '+30 days 23:59:59');

        self::assertSame(403, $this->calDavPut('member@test.local', $car, 'clash', '+30 days', '+31 days'));
        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'free', '+32 days', '+33 days'));
    }

    public function testDeclinedAndMaybeDoNotBlockTheSlot(): void
    {
        [$owner, , $car] = $this->approvalCar();
        $this->booking($car, $owner, 'declined', '+30 days 00:00:00', '+30 days 23:59:59');
        $this->booking($car, $owner, 'maybe', '+32 days 00:00:00', '+32 days 23:59:59');

        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'a', '+30 days', '+31 days'));
        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'b', '+32 days', '+33 days'));
    }

    public function testWithoutApprovalOverlapsStillOnlyWarn(): void
    {
        [$owner, , $car] = $this->approvalCar();
        $car->setBookingApproval(false);
        $this->em()->flush();
        $this->booking($car, $owner, 'fixed', '+30 days 00:00:00', '+30 days 23:59:59');

        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'overlap', '+30 days', '+31 days'));
    }

    public function testCalendarFeedShowsRequestsAsTentativeAndHidesDeclined(): void
    {
        [$owner, $member, $car] = $this->approvalCar();
        $this->booking($car, $member, 'requested', '+10 days 10:00', '+10 days 12:00');
        $this->booking($car, $member, 'declined', '+12 days 10:00', '+12 days 12:00');
        $this->client->loginUser($owner);

        $from = (new \DateTimeImmutable('first day of this month -1 month'))->format('Y-m-d');
        $to = (new \DateTimeImmutable('last day of next month +1 month'))->format('Y-m-d');
        $this->client->request('GET', '/fc-load-events?start='.$from.'&end='.$to.'&timeZone=UTC');
        $events = json_decode((string) $this->client->getResponse()->getContent(), true);

        self::assertCount(1, $events);
        self::assertContains('booking-tentative', $events[0]['classNames'] ?? []);
    }

    public function testCalDavFeedOmitsDeclinedRequests(): void
    {
        [$owner, $member, $car] = $this->approvalCar();
        $declined = $this->booking($car, $member, 'declined', '+12 days 00:00:00', '+12 days 23:59:59');

        $path = '/caldav/calendars/'.rawurlencode('owner@test.local').'/car-'.$car->getId().'/booking-'.$declined->getId().'.ics';
        $this->client->request('GET', $path, [], [], ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode('owner@test.local:'.self::PASSWORD)]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testNonAdminCannotSwitchApprovalOffThroughTheCarForm(): void
    {
        [$owner, $member, $car] = $this->approvalCar();
        $values = $this->carFormValuesAs($owner);
        unset($values['car_form']['bookingApproval']);

        $this->client->loginUser($member);
        $this->client->request('POST', '/admin/car/edit', $values);
        self::assertResponseStatusCodeSame(403);
        $this->em()->clear();
        self::assertTrue($this->em()->getRepository(Car::class)->find($car->getId())->isBookingApproval());
    }

    public function testNonAdminCannotSwitchApprovalOnThroughTheCarForm(): void
    {
        [$owner, $member, $car] = $this->approvalCar();
        $car->setBookingApproval(false);
        $this->em()->flush();
        $values = $this->carFormValuesAs($owner);
        $values['car_form']['bookingApproval'] = '1';

        $this->client->loginUser($member);
        $this->client->request('POST', '/admin/car/edit', $values);
        self::assertResponseStatusCodeSame(403);
        $this->em()->clear();
        self::assertFalse($this->em()->getRepository(Car::class)->find($car->getId())->isBookingApproval());
    }

    /** The car form as its admin sees it, so a member's POST carries a valid token and every field. */
    private function carFormValuesAs(User $admin): array
    {
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/car/edit');

        return $crawler->filterXPath('//form[.//*[starts-with(@name,"car_form[")]]')->form()->getPhpValues();
    }

    public function testAdminCanSwitchApprovalThroughTheCarForm(): void
    {
        [$owner, , $car] = $this->approvalCar();
        $this->client->loginUser($owner);

        $crawler = $this->client->request('GET', '/admin/car/edit');
        $values = $crawler->filterXPath('//form[.//*[starts-with(@name,"car_form[")]]')->form()->getPhpValues();
        unset($values['car_form']['bookingApproval']);
        $this->client->request('POST', '/admin/car/edit', $values);
        $this->em()->clear();
        self::assertFalse($this->em()->getRepository(Car::class)->find($car->getId())->isBookingApproval());
    }

    public function testBookingWithoutEditorOnAnApprovalCarFailsClosed(): void
    {
        [, $member, $car] = $this->approvalCar();
        $b = new Booking();
        $b->setCar($car);
        $b->setUser($member);
        $b->setStatus('fixed');
        $b->setTitle('No editor');
        $b->setStartDate(new \DateTime('+40 days'));
        $b->setEndDate(new \DateTime('+41 days'));
        static::getContainer()->get(\App\Service\BookingService::class)->createBooking($b);

        self::assertSame('requested', $b->getStatus());
    }

    public function testMemberCannotSetDeclinedOrRequestedByHandWhenApprovalIsOff(): void
    {
        [, $member, $car] = $this->approvalCar();
        $car->setBookingApproval(false);
        $this->em()->flush();
        $b = new Booking();
        $b->setCar($car);
        $b->setUser($member);
        $b->setEditor($member);
        $b->setStatus('declined');
        $b->setTitle('Hide me');
        $b->setStartDate(new \DateTime('+40 days'));
        $b->setEndDate(new \DateTime('+41 days'));
        static::getContainer()->get(\App\Service\BookingService::class)->createBooking($b);

        self::assertSame('fixed', $b->getStatus());
    }

    public function testDecisionNoteIsNotInTheApiReadGroup(): void
    {
        $attrs = (new \ReflectionProperty(Booking::class, 'decisionNote'))->getAttributes(\Symfony\Component\Serializer\Annotation\Groups::class);
        $groups = $attrs ? $attrs[0]->getArguments()[0] : [];
        self::assertNotContains('booking:read', (array) $groups);
    }

    public function testCreatorCanSwitchApprovalOnWhenAddingACar(): void
    {
        $user = $this->createUser('creator@test.local', name: 'Creator');
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/admin/car/new');
        $form = $crawler->filterXPath('//form')->form([
            'car_form[name]' => 'Approved Car',
            'car_form[licensePlate]' => 'B-AP-1',
            'car_form[mileage]' => 1000,
            'car_form[milageUnit]' => 'km',
            'car_form[currency]' => 'EUR',
            'car_form[make]' => 'Kombi',
            'car_form[vendor]' => 'Coop',
            'car_form[fuelType]' => 'hybrid',
        ]);
        $form['car_form[bookingApproval]']->tick();
        $this->client->submit($form);

        $this->em()->clear();
        self::assertTrue($this->em()->getRepository(Car::class)->findOneBy(['name' => 'Approved Car'])->isBookingApproval());
    }

    public function testDecisionRoutesRefuseGet(): void
    {
        [$owner, $member, $car] = $this->approvalCar();
        $b = $this->booking($car, $member, 'requested', '+30 days 00:00:00', '+30 days 23:59:59');
        $this->client->loginUser($owner);
        foreach (['approve', 'decline'] as $action) {
            $this->client->request('GET', '/admin/booking/'.$b->getId().'/'.$action);
            self::assertResponseStatusCodeSame(405);
        }
    }
}
