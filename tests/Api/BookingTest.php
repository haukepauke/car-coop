<?php

namespace App\Tests\Api;

use App\Entity\Booking;

class BookingTest extends ApiTestCase
{
    protected static int $bookingId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $em   = static::em();
        $car  = $em->find(\App\Entity\Car::class,  static::$carId);
        $user = $em->find(\App\Entity\User::class, static::$userId);

        $booking = new Booking();
        $booking->setStartDate(new \DateTime('+30 days'));
        $booking->setEndDate(new \DateTime('+37 days'));
        $booking->setStatus('fixed');
        $booking->setTitle('API Test Booking');
        $booking->setCar($car);
        $booking->setUser($user);
        $booking->setEditor($user);
        $em->persist($booking);
        $em->flush();

        static::$bookingId = $booking->getId();
    }

    private function bookingIri(): string
    {
        return '/api/bookings/' . static::$bookingId;
    }

    // ── GET ───────────────────────────────────────────────────────────────────

    public function testGetCollectionReturns200(): void
    {
        $response = static::authClient()->request('GET', '/api/bookings');

        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        $this->assertArrayHasKey('member', $data);
    }

    public function testGetItemReturns200(): void
    {
        $response = static::authClient()->request('GET', $this->bookingIri());

        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        $this->assertSame(static::$bookingId, $data['id']);
        $this->assertSame('fixed', $data['status']);
        $this->assertSame('API Test Booking', $data['title']);
    }

    public function testGetCollectionUnauthenticatedReturns401(): void
    {
        static::createClient()->request('GET', '/api/bookings');
        $this->assertResponseStatusCodeSame(401);
    }

    // ── POST ──────────────────────────────────────────────────────────────────

    public function testPostCreatesBooking(): void
    {
        $start = (new \DateTime('+60 days'))->format(\DateTime::ATOM);
        $end   = (new \DateTime('+67 days'))->format(\DateTime::ATOM);

        $response = static::authClient()->request('POST', '/api/bookings', [
            'json' => [
                'startDate' => $start,
                'endDate'   => $end,
                'status'    => 'maybe',
                'title'     => 'New booking via API',
                'car'       => static::carIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $data = $response->toArray();
        $this->assertSame('maybe', $data['status']);
        $this->assertArrayHasKey('editor', $data);
        $this->assertLastCarActivity('booking_created');
    }

    public function testPostIntoABlackoutIsRefusedForAMember(): void
    {
        $em = static::em();
        $blackout = new \App\Entity\CarBlackout();
        $blackout->setCar($em->find(\App\Entity\Car::class, static::$carId));
        $blackout->setStartDate(new \DateTime('+200 days'));
        $blackout->setEndDate(new \DateTime('+210 days'));
        $blackout->setReason('Owner away');
        $em->persist($blackout);
        $em->flush();

        $response = static::authClient()->request('POST', '/api/bookings', [
            'json' => [
                'startDate' => (new \DateTime('+205 days'))->format(\DateTime::ATOM),
                'endDate'   => (new \DateTime('+206 days'))->format(\DateTime::ATOM),
                'status'    => 'fixed',
                'car'       => static::carIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('Owner away', $response->getContent(false));
    }

    private function ownBookingAndBlackout(string $bookingFrom, string $bookingTo, string $blackFrom, string $blackTo): Booking
    {
        $em = static::em();
        $car = $em->find(\App\Entity\Car::class, static::$carId);
        $user = $em->find(\App\Entity\User::class, static::$userId);
        $booking = new Booking();
        $booking->setStartDate(new \DateTime($bookingFrom));
        $booking->setEndDate(new \DateTime($bookingTo));
        $booking->setStatus('fixed');
        $booking->setTitle('Before the blackout');
        $booking->setCar($car);
        $booking->setUser($user);
        $booking->setEditor($user);
        $em->persist($booking);
        $blackout = new \App\Entity\CarBlackout();
        $blackout->setCar($car);
        $blackout->setStartDate(new \DateTime($blackFrom));
        $blackout->setEndDate(new \DateTime($blackTo));
        $em->persist($blackout);
        $em->flush();

        return $booking;
    }

    public function testPutWithUnchangedDatesSurvivesALaterBlackout(): void
    {
        $booking = $this->ownBookingAndBlackout('+300 days 10:00', '+302 days 10:00', '+299 days 00:00:00', '+303 days 23:59:59');
        $id = $booking->getId();
        $before = static::em()->getRepository(Booking::class)->count([]);

        static::authClient()->request('PUT', '/api/bookings/'.$id, [
            'json' => [
                'startDate' => (new \DateTime('+300 days 10:00'))->format(\DateTime::ATOM),
                'endDate'   => (new \DateTime('+302 days 10:00'))->format(\DateTime::ATOM),
                'status'    => 'fixed',
                'title'     => 'Renamed',
                'car'       => static::carIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseIsSuccessful();
        static::em()->clear();
        self::assertSame($before, static::em()->getRepository(Booking::class)->count([]), 'no duplicate row');
        self::assertSame('Renamed', static::em()->find(Booking::class, $id)->getTitle());
    }

    public function testPutMovingAnExistingBookingIntoABlackoutIsRefused(): void
    {
        $booking = $this->ownBookingAndBlackout('+320 days 10:00', '+321 days 10:00', '+340 days 00:00:00', '+345 days 23:59:59');

        static::authClient()->request('PUT', '/api/bookings/'.$booking->getId(), [
            'json' => [
                'startDate' => (new \DateTime('+341 days 10:00'))->format(\DateTime::ATOM),
                'endDate'   => (new \DateTime('+342 days 10:00'))->format(\DateTime::ATOM),
                'status'    => 'fixed',
                'title'     => 'Moved',
                'car'       => static::carIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testPostStartingOnTheLastSecondOfABlockedDayIsRefused(): void
    {
        $this->ownBookingAndBlackout('+360 days 10:00', '+361 days 10:00', '+380 days 00:00:00', '+385 days 23:59:59');

        static::authClient()->request('POST', '/api/bookings', [
            'json' => [
                'startDate' => (new \DateTime('+385 days 23:59:59'))->format(\DateTime::ATOM),
                'endDate'   => (new \DateTime('+386 days 12:00'))->format(\DateTime::ATOM),
                'status'    => 'fixed',
                'car'       => static::carIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testPostRejectsUserOutsideSelectedCar(): void
    {
        $start = (new \DateTime('+70 days'))->format(\DateTime::ATOM);
        $end   = (new \DateTime('+77 days'))->format(\DateTime::ATOM);

        static::authClient()->request('POST', '/api/bookings', [
            'json' => [
                'startDate' => $start,
                'endDate'   => $end,
                'status'    => 'fixed',
                'car'       => static::carIri(),
                'user'      => static::otherUserIri(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testPostUnauthenticatedReturns401(): void
    {
        $start = (new \DateTime('+60 days'))->format(\DateTime::ATOM);
        $end   = (new \DateTime('+67 days'))->format(\DateTime::ATOM);

        static::createClient()->request('POST', '/api/bookings', [
            'json' => [
                'startDate' => $start,
                'endDate'   => $end,
                'status'    => 'fixed',
                'car'       => static::carIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    // ── PUT ───────────────────────────────────────────────────────────────────

    public function testPutUpdatesBooking(): void
    {
        $start = (new \DateTime('+30 days'))->format(\DateTime::ATOM);
        $end   = (new \DateTime('+40 days'))->format(\DateTime::ATOM);

        $response = static::authClient()->request('PUT', $this->bookingIri(), [
            'json' => [
                'startDate' => $start,
                'endDate'   => $end,
                'status'    => 'maybe',
                'title'     => 'Updated title',
                'car'       => static::carIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        self::assertSame(static::$bookingId, $data['id']);
        $this->assertSame('maybe', $data['status']);
        $this->assertSame('Updated title', $data['title']);
        $this->assertLastCarActivity('booking_updated');
    }

    public function testPutCannotReassignBookingToAnotherCar(): void
    {
        $start = (new \DateTime('+30 days'))->format(\DateTime::ATOM);
        $end   = (new \DateTime('+40 days'))->format(\DateTime::ATOM);

        static::authClient()->request('PUT', $this->bookingIri(), [
            'json' => [
                'startDate' => $start,
                'endDate'   => $end,
                'status'    => 'maybe',
                'title'     => 'Updated title',
                'car'       => static::otherCarIri(),
                'user'      => static::userIri(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(403);
        // Read persisted state after the denied request, bypassing the deserialized object.
        static::em()->clear();
        $booking = static::em()->getRepository(Booking::class)->find(static::$bookingId);
        $this->assertInstanceOf(Booking::class, $booking);
        $this->assertSame(static::$carId, $booking->getCar()?->getId());
    }

    // ── DELETE ────────────────────────────────────────────────────────────────

    public function testDeleteBooking(): void
    {
        static::authClient()->request('DELETE', $this->bookingIri());
        $this->assertResponseStatusCodeSame(204);
    }
}
