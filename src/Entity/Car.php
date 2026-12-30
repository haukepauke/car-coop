<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Enum\CarActivity;
use App\Repository\CarRepository;
use App\Service\CurrencyService;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CarRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(security: 'is_granted("ROLE_USER")'),
        new Get(normalizationContext: ['groups' => ['car:read', 'user:read', 'car:calendar']], security: 'is_granted("ROLE_USER") and object.hasUser(user)'),
    ],
    normalizationContext: ['groups' => ['car:read', 'user:read']],
    order: ['name' => 'ASC'],
)]
class Car
{
    use HasProfilePicture;

    public const PICTURE_DIRECTORY = 'cars';
    public const AVATARS = [
        'bubble-car', 'camper', 'cargo-bike', 'ice-cream-van', 'off-road', 'pickup', 'scooter', 'wagon',
    ];
    public const MILEAGE_UNITS = ['km', 'mi'];
    public const CURRENCIES = CurrencyService::CURRENCIES;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[Groups(['car:read'])]
    private $id;

    #[ORM\Column(type: 'string', length: 30)]
    #[Assert\NotBlank()]
    #[Assert\Length(max: 30)]
    #[Groups(['car:read'])]
    private $name;

    #[ORM\Column(type: 'string', length: 15, nullable: true)]
    #[Assert\Length(max: 15)]
    #[Groups(['car:read'])]
    private $licensePlate;

    #[ORM\Column(type: 'integer')]
    #[Assert\PositiveOrZero(message: 'car.positive_value')]
    #[Groups(['car:read'])]
    private $mileage;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['car:read'])]
    private $make;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['car:read'])]
    private $vendor;

    #[ORM\OneToMany(mappedBy: 'car', targetEntity: Trip::class, orphanRemoval: true)]
    private $trips;

    #[ORM\OneToMany(mappedBy: 'car', targetEntity: Expense::class, orphanRemoval: true)]
    private $expenses;

    #[ORM\OneToMany(mappedBy: 'car', targetEntity: UserType::class, orphanRemoval: true)]
    private $userTypes;

    #[ORM\Column(type: 'string', length: 10)]
    #[Assert\Choice(choices: Car::MILEAGE_UNITS)]
    #[Groups(['car:read'])]
    private $milageUnit;

    #[ORM\OneToMany(mappedBy: 'car', targetEntity: Payment::class, orphanRemoval: true)]
    private $payments;

    #[ORM\OneToMany(mappedBy: 'car', targetEntity: Booking::class, orphanRemoval: true)]
    private $bookings;

    #[ORM\OneToMany(mappedBy: 'car', targetEntity: ParkingLocation::class, orphanRemoval: true)]
    private $parkingLocations;

    #[ORM\OneToMany(mappedBy: 'car', targetEntity: CarBlackout::class, orphanRemoval: true)]
    private $blackouts;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['car:read'])]
    private $profilePicturePath;

    #[ORM\Column(type: 'string', length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    #[Groups(['car:read'])]
    private ?string $fuelType = null;

    #[ORM\Column(type: 'float', nullable: true)]
    #[Assert\PositiveOrZero(message: 'car.positive_value')]
    #[Groups(['car:read'])]
    private ?float $fuelConsumption100 = null;

    #[ORM\Column(type: 'string', length: 3)]
    #[Assert\Choice(choices: Car::CURRENCIES)]
    #[Groups(['car:read'])]
    private string $currency = 'EUR';

    #[ORM\OneToOne(mappedBy: 'car', targetEntity: CarHandbook::class, orphanRemoval: true)]
    private ?CarHandbook $handbook = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastActivityDate = null;

    #[ORM\Column(length: 32, nullable: true, enumType: CarActivity::class)]
    private ?CarActivity $lastActivityType = null;

    public function recordActivity(CarActivity $activity): void
    {
        $this->lastActivityDate = new \DateTimeImmutable('today');
        $this->lastActivityType = $activity;
    }

    public function __construct()
    {
        $this->assignRandomAvatar();
        $this->trips = new ArrayCollection();
        $this->expenses = new ArrayCollection();
        $this->parkingLocations = new ArrayCollection();
        $this->userTypes = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->bookings = new ArrayCollection();
        $this->blackouts = new ArrayCollection();
    }

    /**
     * @return Collection<int, CarBlackout>
     */
    public function getBlackouts(): Collection
    {
        return $this->blackouts;
    }

    /** @return list<array{startDate: string, endDate: string, reason: ?string}> */
    #[Groups(['car:calendar'])]
    public function getCalendarBlackouts(): array
    {
        return array_map(static fn (CarBlackout $period): array => [
            'startDate' => $period->getStartDate()->format('Y-m-d'),
            'endDate' => $period->getEndDate()->format('Y-m-d'),
            'reason' => $period->getReason(),
        ], $this->blackouts->getValues());
    }

    public function __toString(): string
    {
        return $this->getName();
    }

    #[Groups(['car:read'])]
    public function getAvatar(): ?string
    {
        return $this->avatar;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLicensePlate(): ?string
    {
        return $this->licensePlate;
    }

    public function setLicensePlate(?string $licensePlate): self
    {
        $this->licensePlate = $licensePlate;

        return $this;
    }

    public function getMileage(): ?int
    {
        return $this->mileage;
    }

    public function setMileage(int $mileage): self
    {
        $this->mileage = $mileage;

        return $this;
    }

    public function getMake(): ?string
    {
        return $this->make;
    }

    public function setMake(?string $make): self
    {
        $this->make = $make;

        return $this;
    }

    public function getVendor(): ?string
    {
        return $this->vendor;
    }

    public function setVendor(?string $vendor): self
    {
        $this->vendor = $vendor;

        return $this;
    }

    /**
     * @return Collection<int, Trip>
     */
    public function getTrips(): Collection
    {
        return $this->trips;
    }

    public function addTrip(Trip $trip): self
    {
        if (!$this->trips->contains($trip)) {
            $this->trips[] = $trip;
            $trip->setCar($this);
        }

        return $this;
    }

    public function removeTrip(Trip $trip): self
    {
        if ($this->trips->removeElement($trip)) {
            // set the owning side to null (unless already changed)
            if ($trip->getCar() === $this) {
                $trip->setCar(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Expense>
     */
    public function getExpenses(): Collection
    {
        return $this->expenses;
    }

    public function addExpense(Expense $expense): self
    {
        if (!$this->expenses->contains($expense)) {
            $this->expenses[] = $expense;
            $expense->setCar($this);
        }

        return $this;
    }

    public function removeExpense(Expense $expense): self
    {
        if ($this->expenses->removeElement($expense)) {
            // set the owning side to null (unless already changed)
            if ($expense->getCar() === $this) {
                $expense->setCar(null);
            }
        }

        return $this;
    }

    /**
     * Get the value of name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Set the value of name.
     *
     * @param mixed $name
     */
    public function setName($name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @return Collection<int, UserType>
     */
    public function getUserTypes(): Collection
    {
        return $this->userTypes;
    }

    public function addUserType(UserType $userType): self
    {
        if (!$this->userTypes->contains($userType)) {
            $this->userTypes[] = $userType;
            $userType->setCar($this);
        }

        return $this;
    }

    public function removeUserType(UserType $userType): self
    {
        if ($this->userTypes->removeElement($userType)) {
            // set the owning side to null (unless already changed)
            if ($userType->getCar() === $this) {
                $userType->setCar(null);
            }
        }

        return $this;
    }

    public function getMilageUnit(): ?string
    {
        return $this->milageUnit;
    }

    public function setMilageUnit(string $milageUnit): self
    {
        $this->milageUnit = $milageUnit;

        return $this;
    }

    /**
     * Returns true if the user given is also a user of the car.
     */
    public function hasUser(User $user): bool
    {
        foreach ($this->userTypes as $group) {
            if ($group->isActive() && $group->getUsers()->contains($user)) {
                return true;
            }
        }

        return false;
    }

    public function hasActiveAdmin(): bool
    {
        foreach ($this->userTypes as $group) {
            if ($group->isActive() && $group->isAdmin() && $group->getUsers()->exists(
                static fn(int $key, User $member): bool => $member->isActive() && $member->isVerified()
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns true if the user is in an admin-flagged user group of this car.
     */
    public function isAdminUser(User $user): bool
    {
        if (!$user->isActive() || !$user->isVerified()) {
            return false;
        }

        foreach ($this->userTypes as $userType) {
            if ($userType->isActive() && $userType->isAdmin() && $userType->getUsers()->contains($user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns true if the user belongs to an active, non-occasional user group of this car.
     */
    public function canManageHandbook(User $user): bool
    {
        foreach ($this->userTypes as $userType) {
            if (
                $userType->isActive()
                && !$userType->isOccasionalUse()
                && $userType->getUsers()->contains($user)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function addPayment(Payment $payment): self
    {
        if (!$this->payments->contains($payment)) {
            $this->payments[] = $payment;
            $payment->setCar($this);
        }

        return $this;
    }

    public function removePayment(Payment $payment): self
    {
        if ($this->payments->removeElement($payment)) {
            // set the owning side to null (unless already changed)
            if ($payment->getCar() === $this) {
                $payment->setCar(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Booking>
     */
    public function getBookings(): Collection
    {
        return $this->bookings;
    }

    public function addBooking(Booking $booking): self
    {
        if (!$this->bookings->contains($booking)) {
            $this->bookings[] = $booking;
            $booking->setCar($this);
        }

        return $this;
    }

    public function removeBooking(Booking $booking): self
    {
        if ($this->bookings->removeElement($booking)) {
            // set the owning side to null (unless already changed)
            if ($booking->getCar() === $this) {
                $booking->setCar(null);
            }
        }

        return $this;
    }

    public function getHandbook(): ?CarHandbook
    {
        return $this->handbook;
    }

    public function setHandbook(?CarHandbook $handbook): self
    {
        $this->handbook = $handbook;

        if ($handbook !== null && $handbook->getCar() !== $this) {
            $handbook->setCar($this);
        }

        return $this;
    }

    public function getUsers(): ArrayCollection
    {
        $users = new ArrayCollection();

        foreach ($this->getUserTypes() as $userType) {
            foreach ($userType->getUsers() as $user) {
                $users->add($user);
            }
        }

        return $users;
    }

    #[Groups(['car:read'])]
    public function getMembers(): ArrayCollection
    {
        return $this->getActiveUsers();
    }

    public function getActiveUsers(): ArrayCollection
    {
        $activeUsers = [];
        foreach ($this->userTypes as $group) {
            if (!$group->isActive()) {
                continue;
            }
            foreach ($group->getUsers() as $user) {
                if ($user->isActive()) {
                    $activeUsers[spl_object_id($user)] = $user;
                }
            }
        }

        return new ArrayCollection(array_values($activeUsers));
    }

    public function getDistanceTravelled(DateTime $start, DateTime $end): int
    {
        $distance = 0;
        foreach ($this->trips as $trip) {
            if ($trip->getStartDate() > $start && $trip->getEndDate() < $end) {
                $distance += $trip->getMileage();
            }
        }

        return $distance;
    }

    public function getMoneySpent(?DateTime $start = null, ?DateTime $end = null, ?string $type = null): float
    {
        $moneySpent = 0.0;

        if (null === $start) {
            $start = new \DateTime('2000-01-01');
        }

        if (null === $end) {
            $end = new \DateTime();
        }

        foreach ($this->expenses as $expense) {
            if (
                $expense->getDate() > $start && 
                $expense->getDate() < $end &&
                ($type === null || $type == $expense->getType())) {
                $moneySpent += $expense->getAmount();
            }
        }

        return $moneySpent;
    }

    public function getParkingLocations(): Collection
    {
        return $this->parkingLocations;
    }

    public function getFuelType(): ?string
    {
        return $this->fuelType;
    }

    public function setFuelType(?string $fuelType): self
    {
        $this->fuelType = $fuelType;

        return $this;
    }

    public function getFuelConsumption100(): ?float
    {
        return $this->fuelConsumption100;
    }

    public function setFuelConsumption100(?float $fuelConsumption100): self
    {
        $this->fuelConsumption100 = $fuelConsumption100;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = $currency;

        return $this;
    }

    public function getCurrencySymbol(): string
    {
        return CurrencyService::getSymbol($this->currency);
    }

    public function getCalculatedCosts(DateTime $start, DateTime $end): float {
        $moneySpent = $this->getMoneySpent($start, $end);
        $distanceTravelled = $this->getDistanceTravelled($start, $end);
        if($distanceTravelled > 0){
            return floatval( $moneySpent / $distanceTravelled);
        } else {
            return floatval(0);
        }
    }
}
