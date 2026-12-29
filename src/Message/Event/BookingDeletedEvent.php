<?php

namespace App\Message\Event;

use App\Entity\Booking;
use App\Entity\Car;

class BookingDeletedEvent extends PushEvent
{
    public function __construct(
        private readonly int $carId,
        private readonly string $title,
        private readonly string $bookerName,
        private readonly string $startDate,
        private readonly string $endDate,
        Car $car,
        ?int $actorId,
    ) {
        parent::__construct($car, $actorId);
    }

    public static function fromBooking(Booking $booking, ?int $actorId): self
    {
        return new self(
            $booking->getCar()->getId(),
            (string) $booking->getTitle(),
            $booking->getUser()->getName(),
            $booking->getStartDate()->format('Y-m-d H:i'),
            $booking->getEndDate()->format('Y-m-d H:i'),
            $booking->getCar(),
            $actorId,
        );
    }

    public function getCarId(): int    { return $this->carId; }
    public function getTitle(): string { return $this->title; }
    public function getBookerName(): string { return $this->bookerName; }
    public function getStartDate(): string  { return $this->startDate; }
    public function getEndDate(): string    { return $this->endDate; }
}
