<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;

final class CarShowUpcomingBookingsScenarioTest extends ScenarioTestCase
{
    public function testNextThreeBookingsIncludeNextYearAndAreSortedByStartDate(): void
    {
        $user = $this->createUser('car-show-bookings@test.local', name: 'Car Show Booker');
        [$car] = $this->createCarMembership($user, 'Sorted Car');

        $nextYear = (int) date('Y') + 1;
        $this->createBooking($car, $user, 'Past', 'yesterday 10:00', 'yesterday 12:00');
        $this->createBooking($car, $user, 'Fourth', "$nextYear-01-03 10:00", "$nextYear-01-03 12:00");
        $this->createBooking($car, $user, 'Third', "$nextYear-01-03 08:00", "$nextYear-01-03 09:00");
        $this->createBooking($car, $user, 'First', 'tomorrow 10:00', 'tomorrow 12:00');
        $this->createBooking($car, $user, 'Second', "$nextYear-01-02 10:00", "$nextYear-01-02 12:00");

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/admin/car/show');

        self::assertResponseIsSuccessful();

        $titles = $crawler
            ->filterXPath('//table[contains(@class, "mobile-data-table")]/tbody/tr/td[4]')
            ->each(static fn($node) => trim($node->text()));

        self::assertSame(['First', 'Second', 'Third'], $titles);
    }

    private function createBooking(\App\Entity\Car $car, \App\Entity\User $user, string $title, string $startDate, string $endDate): void
    {
        $booking = new Booking();
        $booking->setCar($car);
        $booking->setUser($user);
        $booking->setEditor($user);
        $booking->setStatus('fixed');
        $booking->setTitle($title);
        $booking->setStartDate(new \DateTime($startDate));
        $booking->setEndDate(new \DateTime($endDate));

        $this->em()->persist($booking);
        $this->em()->flush();
    }
}
