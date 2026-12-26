<?php

namespace App\Entity;

use App\Repository\CarBlackoutRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A period in which a car cannot be booked by members (owner away, service, winter tyres ...).
 * Whole days: startDate is 00:00:00 of the first day, endDate is 23:59:59 of the last day.
 */
#[ORM\Entity(repositoryClass: CarBlackoutRepository::class)]
#[ORM\Table(name: 'car_blackout')]
#[ORM\Index(name: 'IDX_CAR_BLACKOUT_CAR', columns: ['car_id'])]
class CarBlackout
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Car::class, inversedBy: 'blackouts')]
    #[ORM\JoinColumn(name: 'car_id', nullable: false, onDelete: 'CASCADE')]
    private ?Car $car = null;

    #[ORM\Column(type: 'datetime')]
    #[Assert\NotNull]
    private ?\DateTimeInterface $startDate = null;

    #[ORM\Column(type: 'datetime')]
    #[Assert\NotNull]
    #[Assert\Expression('this.getEndDate() >= this.getStartDate()', message: 'car_blackout.end_before_start')]
    private ?\DateTimeInterface $endDate = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $reason = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCar(): ?Car
    {
        return $this->car;
    }

    public function setCar(?Car $car): self
    {
        $this->car = $car;

        return $this;
    }

    public function getStartDate(): ?\DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(?\DateTimeInterface $startDate): self
    {
        $this->startDate = $startDate ? \DateTime::createFromInterface($startDate)->setTime(0, 0, 0) : null;

        return $this;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeInterface $endDate): self
    {
        $this->endDate = $endDate ? \DateTime::createFromInterface($endDate)->setTime(23, 59, 59) : null;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): self
    {
        $this->reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        return $this;
    }
}
