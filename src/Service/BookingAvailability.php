<?php

namespace App\Service;

use App\Entity\Car;
use App\Entity\CarBlackout;
use App\Entity\User;
use App\Entity\Booking;
use App\Repository\BookingRepository;
use App\Repository\CarBlackoutRepository;

/**
 * The one decision "may this actor put a booking on these dates?" for every way of booking (web form, API, CalDAV).
 * Adapters keep their own error shape (form violation, API violation, CalDAV 403); they must not decide for themselves
 * who may override a blackout or when an existing booking is exempt.
 *
 * Rules: car admins may book through a blackout (their own use of the car); a booking whose dates did not change is
 * never re-checked (a blackout does not touch what was booked before it); everyone else is refused when the interval
 * touches a blackout.
 */
class BookingAvailability
{
    public function __construct(
        private readonly CarBlackoutRepository $blackouts,
        private readonly BookingRepository $bookings,
    ) {
    }

    /**
     * @param array{0: \DateTimeInterface, 1: \DateTimeInterface}|null $previous the persisted [start, end] when editing
     *
     * @return CarBlackout|null the blackout that blocks the booking, or null when it is allowed
     */
    public function blockingBlackout(
        User $actor,
        Car $car,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        ?array $previous = null,
    ): ?CarBlackout {
        if ($car->isAdminUser($actor)) {
            return null;
        }
        if (null !== $previous && $previous[0] == $start && $previous[1] == $end) {
            return null;
        }

        return $this->blackouts->findOverlapping($car, $start, self::normalizedEnd($start, $end))[0] ?? null;
    }

    /**
     * Owner approval: with the switch on, a request or an approved booking occupies its slot, so a member cannot
     * take it too (without approval overlaps stay what they always were: a warning). Admins are exempt, as for
     * blackouts. 'maybe' and 'declined' bookings never block.
     *
     * @return Booking|null the booking that occupies the slot, or null when it is free
     */
    public function blockingBooking(User $actor, Car $car, \DateTimeInterface $start, \DateTimeInterface $end, ?Booking $exclude = null): ?Booking
    {
        if (!$car->isBookingApproval() || $car->isAdminUser($actor)) {
            return null;
        }
        foreach ($this->bookings->findOverlappingBookings($car, $start, self::normalizedEnd($start, $end), $exclude) as $other) {
            if (in_array($other->getStatus(), Booking::BLOCKING, true)) {
                return $other;
            }
        }

        return null;
    }

    /** A booking that ends at or before its start (a zero-length interval) still occupies its start second. */
    public static function normalizedEnd(\DateTimeInterface $start, \DateTimeInterface $end): \DateTimeInterface
    {
        if ($end > $start) {
            return $end;
        }

        return \DateTimeImmutable::createFromInterface($start)->modify('+1 second');
    }
}
