<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Booking;
use App\Service\BookingService;
use Symfony\Bundle\SecurityBundle\Security;

class BookingDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly BookingService $bookingService,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof Booking) {
            $this->bookingService->deleteBooking($data, $this->security->getUser()?->getId());
        }

        return null;
    }
}
