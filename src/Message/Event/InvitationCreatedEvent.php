<?php

namespace App\Message\Event;

use App\Entity\Car;

class InvitationCreatedEvent extends PushEvent
{
    public function __construct(private readonly int $invitationId, Car $car, ?int $actorId)
    {
        parent::__construct($car, $actorId);
    }

    public function getInvitationId(): int
    {
        return $this->invitationId;
    }
}
