<?php

namespace App\Message\Event;

use App\Entity\Car;
use App\Entity\UserType;

abstract class PushEvent
{
    public readonly string $eventId;
    public readonly int $occurredAt;
    public readonly int $scopeCarId;
    public readonly ?int $groupId;

    /** @var list<int> */
    public readonly array $memberIds;

    protected function __construct(Car $car, public readonly ?int $actorId, ?UserType $group = null)
    {
        $this->eventId = bin2hex(random_bytes(16));
        $this->occurredAt = time();
        $this->scopeCarId = $car->getId();
        $this->groupId = $group?->getId();

        // Snapshot IDs only. New members must never receive events from before they joined.
        $members = $group?->getUsers() ?? $car->getActiveUsers();
        if ($group && !$group->isActive()) {
            $members = [];
        }
        $ids = [];
        foreach ($members as $member) {
            if ($member->isActive()) {
                $ids[$member->getId()] = $member->getId();
            }
        }
        $this->memberIds = array_values($ids);
    }
}
