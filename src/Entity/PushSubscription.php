<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PushSubscription
{
    #[ORM\Column(length: 64, unique: true)]
    private string $endpointHash;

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
    ) {
        $this->endpointHash = hash('sha256', $endpoint);
    }
}
