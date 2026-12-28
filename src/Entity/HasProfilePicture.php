<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

trait HasProfilePicture
{
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::AVATARS)]
    private ?string $avatar = null;

    private function assignRandomAvatar(): void
    {
        $this->avatar = self::AVATARS[array_rand(self::AVATARS)];
    }

    public function getAvatar(): ?string
    {
        return $this->avatar;
    }

    public function selectAvatar(string $avatar): void
    {
        if (!in_array($avatar, self::AVATARS, true)) {
            throw new \InvalidArgumentException('Unknown avatar');
        }

        $this->avatar = $avatar;
        $this->profilePicturePath = null;
    }

    public function getProfilePicturePath(): ?string
    {
        return $this->profilePicturePath;
    }

    public function setProfilePicturePath(?string $profilePicturePath): self
    {
        $this->profilePicturePath = $profilePicturePath;
        if ($profilePicturePath !== null) {
            $this->avatar = null;
        }

        return $this;
    }
}
