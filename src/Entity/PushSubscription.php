<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PushSubscription
{
    #[ORM\Column]
    public bool $enabled = true;

    public function __construct(
        #[ORM\Id, ORM\Column(length: 36)]
        public readonly string $installationId,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly User $user,
        #[ORM\Column(length: 16)]
        public readonly string $platform,
        #[ORM\Column(type: 'text')]
        public readonly string $endpoint,
        #[ORM\Column(type: 'text')]
        public readonly string $publicKey,
        #[ORM\Column(type: 'text')]
        public readonly string $authSecret,
        #[ORM\Column(length: 64, unique: true)]
        public readonly string $endpointHash,
        #[ORM\Column(length: 64, nullable: true)]
        public readonly ?string $deviceName = null,
    ) {}
}
