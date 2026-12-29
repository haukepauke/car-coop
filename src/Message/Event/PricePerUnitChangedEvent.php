<?php

namespace App\Message\Event;

use App\Entity\UserType;

class PricePerUnitChangedEvent extends PushEvent
{
    private readonly int $userTypeId;

    public function __construct(
        UserType $group,
        private readonly float $oldPrice,
        private readonly float $newPrice,
        int $actorId,
    ) {
        parent::__construct($group->getCar(), $actorId, $group);
        $this->userTypeId = $group->getId();
    }

    public function getUserTypeId(): int
    {
        return $this->userTypeId;
    }

    public function getOldPrice(): float
    {
        return $this->oldPrice;
    }

    public function getNewPrice(): float
    {
        return $this->newPrice;
    }
}
