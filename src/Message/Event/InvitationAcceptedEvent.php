<?php

namespace App\Message\Event;

use App\Entity\Car;

class InvitationAcceptedEvent extends PushEvent
{
    private readonly int $carId;

    public function __construct(
        private readonly int $userId,
        Car $car,
    ) {
        parent::__construct($car, $userId);
        $this->carId = $car->getId();
    }

    public function getUserId(): int { return $this->userId; }
    public function getCarId(): int  { return $this->carId; }
}
