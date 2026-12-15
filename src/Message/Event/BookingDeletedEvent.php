<?php

namespace App\Message\Event;

use App\Entity\Booking;

class BookingDeletedEvent
{
    public function __construct(
        private readonly int $carId,
        private readonly string $title,
        private readonly string $bookerName,
        private readonly string $startDate,
        private readonly string $endDate,
    ) {
    }

    public static function fromBooking(Booking $booking): self
    {
        return new self(
            $booking->getCar()->getId(),
            (string) $booking->getTitle(),
            $booking->getUser()->getName(),
            $booking->getStartDate()->format('Y-m-d H:i'),
            $booking->getEndDate()->format('Y-m-d H:i'),
        );
    }

    public function getCarId(): int    { return $this->carId; }
    public function getTitle(): string { return $this->title; }
    public function getBookerName(): string { return $this->bookerName; }
    public function getStartDate(): string  { return $this->startDate; }
    public function getEndDate(): string    { return $this->endDate; }
}
