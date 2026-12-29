<?php

namespace App\Entity;

use App\Notification\NotificationType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PushPreference
{
    public function __construct(
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly User $user,
        #[ORM\Id, ORM\Column(length: 48)]
        public readonly NotificationType $type,
        #[ORM\Column]
        public bool $enabled = true,
        #[ORM\Column]
        public bool $includeOwn = false,
    ) {}
}
