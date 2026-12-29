<?php

namespace App\Message\Event;

use App\Entity\Car;

class BookingUpdatedEvent extends PushEvent
{
    public function __construct(private readonly int $bookingId, Car $car, ?int $actorId)
    {
        parent::__construct($car, $actorId);
    }

    public function getBookingId(): int
    {
        return $this->bookingId;
    }
}
