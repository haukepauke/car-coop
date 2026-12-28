<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[UniqueEntity(fields: ['email'], message: 'user.email_taken')]
#[ApiResource(
    operations: [
        new GetCollection(security: 'is_granted("ROLE_USER")'),
        new Get(security: 'is_granted("ROLE_USER") and object == user'),
        new Patch(security: 'is_granted("ROLE_USER") and object == user'),
    ],
    normalizationContext: ['groups' => ['user:read']],
    denormalizationContext: ['groups' => ['user:write']],
    order: ['name' => 'ASC'],
)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use HasProfilePicture;

    public const PICTURE_DIRECTORY = 'users';
    public const LOCALES = ['en', 'de', 'nl', 'fr', 'es', 'pl'];
    public const AVATARS = [
        'driver', 'dreamer', 'headphones', 'sunshine', 'pink', 'thinker', 'laugh', 'breeze', 'teal',
    ];
    // Fork: 'auto' follows the device's light or dark setting (TechPorch brand layer); upstream's default is 'paper'.
    public const DEFAULT_THEME = 'auto';
    public const THEMES = [self::DEFAULT_THEME, 'paper', 'light', 'dark', 'classic'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[Groups(['user:read'])]
    private $id;

    #[ORM\Column(type: 'string', length: 180, unique: true)]
    #[Assert\Email()]
    #[Assert\Length(max: 180)]
    #[Groups(['user:read'])]
    private $email;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $pendingEmail = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $emailChangeNonce = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $credentialVersion = 0;

    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank()]
    #[Assert\Length(max: 50)]
    #[Groups(['user:read'])]
    private $name;

    #[ORM\Column(type: 'json')]
    private $roles = [];

    #[ORM\Column(type: 'string')]
    #[Assert\NotCompromisedPassword(message: 'user.password_insecure')]
    private $password;

    #[ORM\OneToMany(mappedBy: 'user', targetEntity: Expense::class, orphanRemoval: true)]
    private $expenses;

    #[ORM\ManyToMany(targetEntity: Trip::class, mappedBy: 'users')]
    private $trips;

    #[ORM\ManyToMany(targetEntity: UserType::class, mappedBy: 'users')]
    private $userTypes;

    #[ORM\Column(type: 'boolean')]
    private $isVerified = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $deactivated = false;

    #[ORM\OneToMany(mappedBy: 'fromUser', targetEntity: Payment::class, orphanRemoval: true)]
    private $paymentsMade;

    #[ORM\OneToMany(mappedBy: 'toUser', targetEntity: Payment::class, orphanRemoval: true)]
    private $paymentsReceived;

    #[ORM\OneToMany(mappedBy: 'createdBy', targetEntity: Invitation::class, orphanRemoval: true)]
    private $invitations;

    #[ORM\OneToMany(mappedBy: 'user', targetEntity: Booking::class, orphanRemoval: true)]
    private $bookings;

    #[ORM\Column(type: 'string', length: 10, nullable: true)]
    #[Assert\Length(max: 10)]
    #[Groups(['user:read'])]
    private $color;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['user:read'])]
    private $profilePicturePath;

    #[ORM\Column(type: 'string', length: 2)]
    #[Assert\Length(max: 2)]
    #[Assert\Choice(choices: User::LOCALES)]
    #[Groups(['user:read', 'user:write'])]
    private $locale;

    #[ORM\Column]
    private ?bool $notifiedOnEvents = false;

    #[ORM\Column]
    private ?bool $notifiedOnOwnEvents = false;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $firstLogin = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastLogin = null;

    #[ORM\Column(type: 'string', length: 10, options: ['default' => self::DEFAULT_THEME])]
    #[Assert\Choice(choices: User::THEMES)]
    private string $themePreference = self::DEFAULT_THEME;

    #[ORM\Column(options: ['default' => true])]
    private bool $showWelcomeTour = true;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastActiveDate = null;

    public function wasActiveToday(): bool
    {
        return $this->lastActiveDate?->format('Y-m-d') === date('Y-m-d');
    }

    public function __construct()
    {
        $this->assignRandomAvatar();
        $this->expenses = new ArrayCollection();
        $this->trips = new ArrayCollection();
        $this->userTypes = new ArrayCollection();
        $this->paymentsMade = new ArrayCollection();
        $this->paymentsReceived = new ArrayCollection();
        $this->invitations = new ArrayCollection();
        $this->bookings = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->getEmail();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        if ($this->email !== $email) {
            $this->invalidateCredentials();
        }
        $this->email = $email;

        return $this;
    }

    public function requestEmailChange(string $email): void
    {
        $this->pendingEmail = $email;
        $this->emailChangeNonce = bin2hex(random_bytes(32));
    }

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    public function getEmailChangeNonce(): ?string
    {
        return $this->emailChangeNonce;
    }

    public function getCredentialVersion(): int
    {
        return $this->credentialVersion;
    }

    private function invalidateCredentials(): void
    {
        ++$this->credentialVersion;
        $this->pendingEmail = null;
        $this->emailChangeNonce = null;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        // Server administration now comes exclusively from SuperAdminVoter.
        $roles = array_values(array_diff($this->roles, ['ROLE_ADMIN']));
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function setRoles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->invalidateCredentials();
        $this->password = $password;

        return $this;
    }

    /**
     * @see UserInterface
     */
    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    /**
     * @return Collection<int, Expense>
     */
    public function getExpenses(): Collection
    {
        return $this->expenses;
    }

    public function getExpensesByPeriod(\DateTime $start, \DateTime $end)
    {
        $expenses = new ArrayCollection();
        foreach ($this->getExpenses() as $expense) {
            if ($expense->getDate() >= $start && $expense->getDate() <= $end) {
                $expenses->add($expense);
            }
        }

        return $expenses;
    }

    public function addExpense(Expense $expense): self
    {
        if (!$this->expenses->contains($expense)) {
            $this->expenses[] = $expense;
            $expense->setUser($this);
        }

        return $this;
    }

    public function removeExpense(Expense $expense): self
    {
        if ($this->expenses->removeElement($expense)) {
            // set the owning side to null (unless already changed)
            if ($expense->getUser() === $this) {
                $expense->setUser(null);
            }
        }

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
            $trip->addUser($this);
        }

        return $this;
    }

    public function removeTrip(Trip $trip): self
    {
        if ($this->trips->removeElement($trip)) {
            $trip->removeUser($this);
        }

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
            $userType->addUser($this);
        }

        return $this;
    }

    public function removeUserType(UserType $userType): self
    {
        if ($this->userTypes->removeElement($userType)) {
            $userType->removeUser($this);
        }

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): self
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPaymentsMade(): Collection
    {
        return $this->paymentsMade;
    }

    public function getPaymentsMadeByPeriod(\DateTime $start, \DateTime $end)
    {
        $payments = new ArrayCollection();
        foreach ($this->getPaymentsMade() as $payment) {
            if ($payment->getDate() >= $start && $payment->getDate() <= $end) {
                $payments->add($payment);
            }
        }

        return $payments;
    }

    public function addPaymentsMade(Payment $paymentsMade): self
    {
        if (!$this->paymentsMade->contains($paymentsMade)) {
            $this->paymentsMade[] = $paymentsMade;
            $paymentsMade->setFromUser($this);
        }

        return $this;
    }

    public function removePaymentsMade(Payment $paymentsMade): self
    {
        if ($this->paymentsMade->removeElement($paymentsMade)) {
            // set the owning side to null (unless already changed)
            if ($paymentsMade->getFromUser() === $this) {
                $paymentsMade->setFromUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPaymentsReceived(): Collection
    {
        return $this->paymentsReceived;
    }

    public function getPaymentsReceivedByPeriod(\DateTime $start, \DateTime $end)
    {
        $payments = new ArrayCollection();
        foreach ($this->getPaymentsReceived() as $payment) {
            if ($payment->getDate() >= $start && $payment->getDate() <= $end) {
                $payments->add($payment);
            }
        }

        return $payments;
    }

    public function addPaymentsReceived(Payment $paymentsReceived): self
    {
        if (!$this->paymentsReceived->contains($paymentsReceived)) {
            $this->paymentsReceived[] = $paymentsReceived;
            $paymentsReceived->setToUser($this);
        }

        return $this;
    }

    public function removePaymentsReceived(Payment $paymentsReceived): self
    {
        if ($this->paymentsReceived->removeElement($paymentsReceived)) {
            // set the owning side to null (unless already changed)
            if ($paymentsReceived->getToUser() === $this) {
                $paymentsReceived->setToUser(null);
            }
        }

        return $this;
    }

    public function getMoneySpent(Car $car, ?\DateTime $start = null, ?\DateTime $end = null): float
    {
        if (null === $start) {
            $start = new \DateTime('2000-01-01');
        }
        if (null === $end) {
            $end = new \DateTime();
        }

        $amount = 0.0;

        foreach ($this->getExpensesByPeriod($start, $end) as $expense) {
            if ($expense->getCar() === $car) {
                $amount += $expense->getAmount();
            }
        }

        foreach ($this->getPaymentsMadeByPeriod($start, $end) as $payment) {
            if ($payment->getCar() === $car) {
                $amount += $payment->getAmount();
            }
        }

        foreach ($this->getPaymentsReceivedByPeriod($start, $end) as $payment) {
            if ($payment->getCar() === $car) {
                $amount -= $payment->getAmount();
            }
        }

        return $amount;
    }

    public function getTripMileage(Car $car, ?\DateTime $start = null, ?\DateTime $end = null): int
    {
        if (null === $start) {
            $start = new \DateTime('2000-01-01');
        }
        if (null === $end) {
            $end = new \DateTime();
        }

        $mileage = 0;

        foreach ($this->getTrips() as $trip) {
            if ($trip->getCar() === $car
                && $trip->getStartDate() > $start
                && $trip->getEndDate() < $end
            ) {
                $numUsers = max(1, $trip->getUsers()->count());
                $mileage += intdiv($trip->getMileage(), $numUsers);
            }
        }

        return $mileage;
    }

    public function getBalance(Car $car): float
    {
        $balance = 0.0;

        foreach ($this->getTrips() as $trip) {
            if ($trip->getCar() === $car) {
                $balance -= $this->getTripCostShare($trip, $car);
            }
        }

        foreach ($this->getExpenses() as $expense) {
            if ($expense->getCar() === $car) {
                $balance += $expense->getAmount();
            }
        }

        foreach ($this->paymentsMade as $payment) {
            if ($payment->getCar() === $car) {
                $balance += $payment->getAmount();
            }
        }

        foreach ($this->getPaymentsReceived() as $payment) {
            if ($payment->getCar() === $car) {
                $balance -= $payment->getAmount();
            }
        }

        return $balance;
    }

    private function getTripCostShare(Trip $trip, Car $car): float
    {
        // Prefer the historical share captured when the trip was recorded.
        // Recomputing from current user group prices would change old balances.
        $recordedCostShare = $trip->getCostShareForUser($this);
        if ($recordedCostShare !== null) {
            return $recordedCostShare;
        }

        if ($trip->getCosts() <= 0.0) {
            return 0.0;
        }

        $numUsers = max(1, $trip->getUsers()->count());

        return $trip->getCosts() / $numUsers;
    }

    /**
     * @return Collection<int, Invitation>
     */
    public function getInvitations(): Collection
    {
        return $this->invitations;
    }

    public function addInvitation(Invitation $invitation): self
    {
        if (!$this->invitations->contains($invitation)) {
            $this->invitations[] = $invitation;
            $invitation->setCreatedBy($this);
        }

        return $this;
    }

    public function removeInvitation(Invitation $invitation): self
    {
        if ($this->invitations->removeElement($invitation)) {
            // set the owning side to null (unless already changed)
            if ($invitation->getCreatedBy() === $this) {
                $invitation->setCreatedBy(null);
            }
        }

        return $this;
    }

    public function getCar(): ?Car
    {
        return $this->getCars()[0] ?? null;
    }

    /**
     * @return Car[]
     */
    public function getCars(): array
    {
        $cars = [];
        foreach ($this->getUserTypes() as $userType) {
            if (!$userType->isActive()) {
                continue;
            }
            $car = $userType->getCar();
            if ($car !== null && !in_array($car, $cars, true)) {
                $cars[] = $car;
            }
        }
        return $cars;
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
            $booking->setUser($this);
        }

        return $this;
    }

    public function removeBooking(Booking $booking): self
    {
        if ($this->bookings->removeElement($booking)) {
            // set the owning side to null (unless already changed)
            if ($booking->getUser() === $this) {
                $booking->setUser(null);
            }
        }

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): self
    {
        $this->locale = $locale;

        return $this;
    }

    public function hasEntries(): bool
    {
        if ($this->getExpenses()->count() > 0
            || $this->getPaymentsMade()->count() > 0
            || $this->getPaymentsReceived()->count() > 0
            || $this->getTrips()->count() > 0) {
            return true;
        }

        return false;
    }

    public function deactivate(): void
    {
        foreach ($this->getCars() as $car) {
            $this->retireFrom($car);
        }
        $this->invalidateCredentials();
        $this->lastActiveDate = null;
        $this->deactivated = true;
    }

    public function retireFrom(Car $car): void
    {
        foreach ($this->getUserTypes()->toArray() as $type) {
            if ($type->getCar() === $car && $type->isActive()) {
                $this->removeUserType($type);
            }
        }

        // Preserve the link used for historical balances, even on older cars.
        $retired = $car->getUserTypes()->findFirst(
            static fn(int $key, UserType $type) => !$type->isActive()
        );
        if ($retired !== null) {
            $this->addUserType($retired);
        }
    }

    public function anonymize(): void
    {
        // anonymize email
        list($first, $last) = explode('@', $this->email);
        $first = str_replace(substr($first, '3'), str_repeat('x', strlen($first) - 3), $first);
        $last = explode('.', $last);
        $last_domain = str_replace(substr($last['0'], '1'), str_repeat('x', strlen($last['0']) - 1), $last['0']);
        $this->email = $first.'@'.$last_domain.'.'.$last['1'];

        // anonymize name
        $this->name = str_replace(substr($this->name, '1'), str_repeat('x', strlen($this->name) - 1), $this->name);
    }

    public function isActive(): bool
    {
        return !$this->deactivated;
    }

    public function isNotifiedOnEvents(): ?bool
    {
        return $this->notifiedOnEvents;
    }

    public function setNotifiedOnEvents(bool $notifiedOnEvents): self
    {
        $this->notifiedOnEvents = $notifiedOnEvents;

        return $this;
    }

    public function isNotifiedOnOwnEvents(): ?bool
    {
        return $this->notifiedOnOwnEvents;
    }

    public function setNotifiedOnOwnEvents(bool $notifiedOnOwnEvents): self
    {
        $this->notifiedOnOwnEvents = $notifiedOnOwnEvents;

        return $this;
    }

    public function getFirstLogin(): ?\DateTimeInterface
    {
        return $this->firstLogin;
    }

    public function setFirstLogin(\DateTimeInterface $firstLogin): self
    {
        $this->firstLogin = $firstLogin;

        return $this;
    }

    public function getLastLogin(): ?\DateTimeInterface
    {
        return $this->lastLogin;
    }

    public function setLastLogin(\DateTimeInterface $lastLogin): self
    {
        $this->lastLogin = $lastLogin;

        return $this;
    }

    public function getThemePreference(): string
    {
        return $this->themePreference;
    }

    public function setThemePreference(string $themePreference): self
    {
        $this->themePreference = $themePreference;

        return $this;
    }

    public function isShowWelcomeTour(): bool
    {
        return $this->showWelcomeTour;
    }

    public function setShowWelcomeTour(bool $showWelcomeTour): self
    {
        $this->showWelcomeTour = $showWelcomeTour;

        return $this;
    }
}
