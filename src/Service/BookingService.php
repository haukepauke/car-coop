<?php

namespace App\Service;

use App\Entity\Booking;
use App\Message\Event\BookingAddedEvent;
use App\Message\Event\BookingDeletedEvent;
use App\Message\Event\BookingUpdatedEvent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

class BookingService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $messageBus,
    ) {}

    public function createBooking(Booking $booking): void
    {
        $this->em->wrapInTransaction(function () use ($booking) {
            $this->em->persist($booking);
            $this->em->flush();
            $this->messageBus->dispatch(new BookingAddedEvent($booking->getId(), $booking->getCar(), $booking->getEditor()?->getId()));
        });
    }

    public function updateBooking(Booking $booking): void
    {
        $this->em->wrapInTransaction(function () use ($booking) {
            $this->em->persist($booking);
            $this->em->flush();
            $this->messageBus->dispatch(new BookingUpdatedEvent($booking->getId(), $booking->getCar(), $booking->getEditor()?->getId()));
        });
    }

    public function deleteBooking(Booking $booking, ?int $actorId = null): void
    {
        $event = BookingDeletedEvent::fromBooking($booking, $actorId);

        $this->em->wrapInTransaction(function () use ($booking, $event) {
            $this->em->remove($booking);
            $this->em->flush();
            $this->messageBus->dispatch($event);
        });
    }
}
