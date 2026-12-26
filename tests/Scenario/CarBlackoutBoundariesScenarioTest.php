<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;
use App\Entity\Car;
use App\Entity\CarBlackout;
use App\Entity\User;
use App\Entity\UserType;

/**
 * Maintainer review of the blackout PR: CalDAV date-only vs floating timed events, the form bound to its car,
 * the calendar band as an all-day event, and the last second of a blocked day.
 */
final class CarBlackoutBoundariesScenarioTest extends ScenarioTestCase
{
    private const PASSWORD = 'ScenarioPass123!';

    /** @return array{0: User, 1: User, 2: Car} owner (admin), member, car */
    private function carWithMember(string $carName = 'Test Car'): array
    {
        $owner = $this->createUser('owner@test.local', name: 'Owner');
        [$car] = $this->createCarMembership($owner, $carName);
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

    private function blackout(Car $car, string $from, string $to): CarBlackout
    {
        $b = new CarBlackout();
        $b->setCar($car);
        $b->setStartDate(new \DateTime($from));
        $b->setEndDate(new \DateTime($to));
        $this->em()->persist($b);
        $this->em()->flush();

        return $b;
    }

    /** @param string $event the VEVENT date lines, e.g. "DTSTART;VALUE=DATE:20270105\r\nDTEND;VALUE=DATE:20270106" */
    private function calDavPut(string $email, Car $car, string $uri, string $event): int
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:{$uri}\r\nDTSTAMP:20270101T080000Z\r\n{$event}\r\nSUMMARY:Test\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $path = '/caldav/calendars/'.rawurlencode($email).'/car-'.$car->getId().'/'.$uri.'.ics';
        $headers = ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode($email.':'.self::PASSWORD)];
        $this->client->request('PUT', $path, [], [], $headers + ['CONTENT_TYPE' => 'text/calendar'], $ics);

        return $this->client->getResponse()->getStatusCode();
    }

    private function day(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier))->format('Ymd');
    }

    // ── CalDAV ────────────────────────────────────────────────────────────────

    public function testCalDavOneDayEventOnTheFirstBlockedDayIsRefused(): void
    {
        [, , $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days');

        $status = $this->calDavPut('member@test.local', $car, 'first-day',
            'DTSTART;VALUE=DATE:'.$this->day('+20 days')."\r\nDTEND;VALUE=DATE:".$this->day('+21 days'));

        self::assertSame(403, $status);
    }

    public function testCalDavMultiDayEventCrossingTheBoundaryIsRefusedAndOutsideIsAllowed(): void
    {
        [, , $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days');

        self::assertSame(403, $this->calDavPut('member@test.local', $car, 'crossing',
            'DTSTART;VALUE=DATE:'.$this->day('+18 days')."\r\nDTEND;VALUE=DATE:".$this->day('+21 days')));
        // the day before the blackout (DTEND is exclusive, so it ends before the 20th) is fine
        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'before',
            'DTSTART;VALUE=DATE:'.$this->day('+18 days')."\r\nDTEND;VALUE=DATE:".$this->day('+20 days')));
    }

    public function testCalDavFloatingTimedEventKeepsItsTimesAndIsChecked(): void
    {
        [, , $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days');

        $d = $this->day('+22 days');
        self::assertSame(403, $this->calDavPut('member@test.local', $car, 'floating-blocked',
            "DTSTART:{$d}T100000\r\nDTEND:{$d}T120000"));

        $free = $this->day('+30 days');
        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'floating-free',
            "DTSTART:{$free}T100000\r\nDTEND:{$free}T120000"));
        $this->em()->clear();
        $booking = $this->em()->getRepository(Booking::class)->findOneBy([]);
        // a timed event is not an all-day event: its end is not moved back a day
        self::assertSame($free, $booking->getEndDate()->format('Ymd'));
        self::assertSame('12:00', $booking->getEndDate()->format('H:i'));
    }

    public static function calendarIntervals(): iterable
    {
        yield 'floating' => ['DTSTART:%sT100000', 'DTEND:%sT120000'];
        yield 'UTC across midnight' => ['DTSTART:%sT230000Z', 'DTEND:%sT010000Z', 1];
        yield 'end in a different zone' => ['DTSTART:%sT100000Z', 'DTEND;TZID=Asia/Tokyo:%sT210000', 0, 'DTEND:%sT120000Z'];
        yield 'named zone' => ['DTSTART;TZID=Europe/Berlin:%sT100000', 'DTEND;TZID=Europe/Berlin:%sT120000'];
        yield 'timed midnight' => ['DTSTART:%sT000000', 'DTEND:%sT000000', 1];
        yield 'all-day' => ['DTSTART;VALUE=DATE:%s', 'DTEND;VALUE=DATE:%s', 1];
        yield 'multiple days' => ['DTSTART;VALUE=DATE:%s', 'DTEND;VALUE=DATE:%s', 3];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('calendarIntervals')]
    public function testCalDavIntervalSurvivesWriteAndRead(string $start, string $end, int $days = 0, ?string $expectedEnd = null): void
    {
        [, , $car] = $this->carWithMember();
        $start = sprintf($start, $this->day('+30 days'));
        $end = sprintf($end, $this->day('+'.(30 + $days).' days'));
        $email = 'member@test.local';
        self::assertSame(201, $this->calDavPut($email, $car, 'round-trip', $start."\r\n".$end));

        $this->em()->clear();
        $booking = $this->em()->getRepository(Booking::class)->findOneBy([]);
        $path = '/caldav/calendars/'.rawurlencode($email).'/car-'.$car->getId().'/booking-'.$booking->getId().'.ics';
        $this->client->request('GET', $path, [], [], [
            'HTTP_AUTHORIZATION' => 'Basic '.base64_encode($email.':'.self::PASSWORD),
        ]);
        self::assertResponseIsSuccessful();
        $lines = explode("\r\n", $this->client->getResponse()->getContent());
        self::assertContains($start, $lines);
        self::assertContains(null === $expectedEnd ? $end : sprintf($expectedEnd, $this->day('+30 days')), $lines);
    }

    public function testCalDavUpdateMovingIntoTheBlackoutIsRefused(): void
    {
        [, $member, $car] = $this->carWithMember();
        $this->blackout($car, '+20 days', '+25 days');

        self::assertSame(201, $this->calDavPut('member@test.local', $car, 'movable',
            'DTSTART;VALUE=DATE:'.$this->day('+40 days')."\r\nDTEND;VALUE=DATE:".$this->day('+41 days')));
        $this->em()->clear();
        $id = $this->em()->getRepository(Booking::class)->findOneBy([])->getId();

        $status = $this->calDavPut('member@test.local', $car, 'booking-'.$id,
            'DTSTART;VALUE=DATE:'.$this->day('+20 days')."\r\nDTEND;VALUE=DATE:".$this->day('+21 days'));

        self::assertSame(403, $status);
    }

    // ── the form is bound to its car ──────────────────────────────────────────

    public function testBlackoutFormSubmittedAfterSwitchingCarsStaysOnTheOriginalCar(): void
    {
        [$owner, , $carA] = $this->carWithMember('Car A');
        [$carB] = $this->createCarMembership($owner, 'Car B');
        $this->client->loginUser($owner);

        // the owner's active car is A (first); open the form
        $this->client->request('POST', '/admin/car/activate/'.$carA->getId());
        $crawler = $this->client->request('GET', '/admin/car/blackout');
        $form = $crawler->filterXPath('//form[.//input[@name="car_blackout_form[startDate]"]]')->form([
            'car_blackout_form[startDate]' => (new \DateTimeImmutable('+10 days'))->format('Y-m-d'),
            'car_blackout_form[endDate]' => (new \DateTimeImmutable('+12 days'))->format('Y-m-d'),
        ]);

        // switch to car B in the same session, then submit the stale form
        $this->client->request('POST', '/admin/car/activate/'.$carB->getId());
        $this->client->submit($form);

        $this->em()->clear();
        $saved = $this->em()->getRepository(CarBlackout::class)->findAll();
        self::assertCount(1, $saved);
        self::assertSame($carA->getId(), $saved[0]->getCar()->getId(), 'saved on the car the form was opened for');
        self::assertSame(0, $this->em()->getRepository(CarBlackout::class)->count(['car' => $carB->getId()]), 'car B stays available');
    }

    // ── the calendar band ─────────────────────────────────────────────────────

    public function testBlackoutBandIsAnAllDayBackgroundEventWithExclusiveEnd(): void
    {
        [$owner, , $car] = $this->carWithMember();
        $this->blackout($car, '+10 days 00:00:00', '+10 days 23:59:59');
        $this->client->loginUser($owner);

        $from = (new \DateTimeImmutable('first day of this month -1 month'))->format('Y-m-d');
        $to = (new \DateTimeImmutable('last day of next month +1 month'))->format('Y-m-d');
        $this->client->request('GET', '/fc-load-events?start='.$from.'&end='.$to.'&timeZone=UTC');
        self::assertResponseIsSuccessful();
        $events = json_decode((string) $this->client->getResponse()->getContent(), true);
        $band = array_values(array_filter($events, static fn($e) => in_array('car-blackout', $e['classNames'] ?? [], true)));

        self::assertCount(1, $band, 'one band');
        self::assertTrue($band[0]['allDay'] ?? false, 'all-day, or the month grid filters it out');
        self::assertSame((new \DateTimeImmutable('+10 days'))->format('Y-m-d'), substr($band[0]['start'], 0, 10));
        self::assertSame((new \DateTimeImmutable('+11 days'))->format('Y-m-d'), substr($band[0]['end'], 0, 10), 'exclusive end: the following day');
    }
}
