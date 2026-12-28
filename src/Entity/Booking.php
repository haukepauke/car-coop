<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\SerializerContextBuilderInterface;
use App\Repository\BookingRepository;
use App\State\BookingDeleteProcessor;
use App\State\BookingStateProcessor;
use App\Validator\BookingNotInBlackout;
use App\Validator\BookingSlotFree;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ApiFilter(SearchFilter::class, properties: ['car' => 'exact'])]
#[ApiResource(
    operations: [
        new GetCollection(security: 'is_granted("ROLE_USER")'),
        new Get(security: 'is_granted("ROLE_USER") and object.getCar().hasUser(user)'),
        new Post(
            security: 'is_granted("ROLE_USER")',
            securityPostDenormalize: 'object.getCar().hasUser(user)',
            validationContext: ['groups' => ['Default', 'booking:create']],
            processor: BookingStateProcessor::class,
        ),
        new Put(
            // The custom processor persists this object directly, bypassing the default PUT merge.
            denormalizationContext: [
                'groups' => ['booking:write'],
                SerializerContextBuilderInterface::ASSIGN_OBJECT_TO_POPULATE => true,
            ],
            security: 'is_granted("ROLE_USER") and object.canEdit(user)',
            securityPostDenormalize: 'object.getCar() === previous_object.getCar()',
            validationContext: ['groups' => ['Default', 'booking:update']],
            processor: BookingStateProcessor::class,
        ),
        new Delete(
            security: 'is_granted("ROLE_USER") and object.canModify(user)',
            processor: BookingDeleteProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['booking:read', 'user:read']],
    denormalizationContext: ['groups' => ['booking:write']],
    order: ['startDate' => 'DESC', 'id' => 'DESC'],
)]
#[BookingNotInBlackout(groups: ['booking:create', 'booking:update'])]
#[BookingSlotFree(groups: ['booking:create', 'booking:update'])]
class Booking
{
    public const STATUS = ['fixed', 'maybe', 'requested', 'declined'];

    /** Statuses that occupy the slot when the car needs approval: nobody else may take it. */
    public const BLOCKING = ['requested', 'fixed'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[Groups(['booking:read'])]
    private $id;

    #[ORM\Column(type: 'datetime')]
    #[Assert\GreaterThan(value: 'today', message: 'booking.not_in_past', groups: ['booking:create'])]
    #[Groups(['booking:read', 'booking:write'])]
    private $startDate;

    #[ORM\Column(type: 'datetime')]
    #[Assert\Expression('this.getEndDate() > this.getStartDate()', message: 'booking.end_before_start')]
    #[Groups(['booking:read', 'booking:write'])]
    private $endDate;

    // SQL DATETIME stores wall time only. Null denotes an all-day or non-CalDAV booking.
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $caldavTimeZone = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['booking:read', 'booking:write'])]
    private $title;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'bookings')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotBlank()]
    #[Groups(['booking:read', 'booking:write'])]
    private $user;

    #[ORM\ManyToOne(targetEntity: Car::class, inversedBy: 'bookings')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotBlank()]
    #[Groups(['booking:read', 'booking:write'])]
    private $car;

    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\Choice(choices: Booking::STATUS)]
    #[Groups(['booking:read', 'booking:write'])]
    private $status;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['booking:read'])]
    private $editor;

    /** Optional reason an admin gave when declining a request. */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $decisionNote = null;

    public function getDecisionNote(): ?string
    {
        return $this->decisionNote;
    }

    public function setDecisionNote(?string $decisionNote): self
    {
        $this->decisionNote = $decisionNote;

        return $this;
    }

    public function canModify(User $user): bool
    {
        return $this->getCar()->hasUser($user) && $this->getUser() === $user;
    }

    public function canEdit(User $user): bool
    {
        return $this->canModify($user) && $this->getEndDate() >= new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStartDate(): ?\DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeInterface $startDate): self
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(\DateTimeInterface $endDate): self
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getCaldavTimeZone(): ?string
    {
        return $this->caldavTimeZone;
    }

    public function setCaldavTimeZone(?string $zone): void
    {
        $this->caldavTimeZone = $zone;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;

        return $this;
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

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getEditor(): ?User
    {
        return $this->editor;
    }

    public function setEditor(?User $editor): self
    {
        $this->editor = $editor;

        return $this;
    }
}
