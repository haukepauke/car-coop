<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Written via DBAL so a concurrent duplicate does not close the EntityManager. */
#[ORM\Entity(readOnly: true)]
#[ORM\Index(columns: ['created_at'])]
class PushDelivery
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $eventId;

    #[ORM\Id, ORM\Column]
    private int $userId;

    #[ORM\Id, ORM\Column(length: 36)]
    private string $installationId;

    #[ORM\Id, ORM\Column(length: 48)]
    private string $type;

    #[ORM\Column(length: 16)]
    private string $status;

    #[ORM\Column]
    private int $createdAt;
}
