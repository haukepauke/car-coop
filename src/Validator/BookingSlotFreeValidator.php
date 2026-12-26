<?php

namespace App\Validator;

use App\Entity\Booking;
use App\Entity\User;
use App\Service\BookingAvailability;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class BookingSlotFreeValidator extends ConstraintValidator
{
    public function __construct(
        private readonly BookingAvailability $availability,
        private readonly Security $security,
    ) {
    }

    public function validate($booking, Constraint $constraint): void
    {
        assert($constraint instanceof BookingSlotFree);

        if (!$booking instanceof Booking) {
            throw new UnexpectedValueException($booking, Booking::class);
        }

        $car = $booking->getCar();
        $start = $booking->getStartDate();
        $end = $booking->getEndDate();
        $actor = $this->security->getUser();
        if (null === $car || null === $start || null === $end || !$actor instanceof User) {
            return;
        }

        if (null !== $this->availability->blockingBooking($actor, $car, $start, $end, $booking)) {
            $this->context->buildViolation($constraint->message)->atPath('startDate')->addViolation();
        }
    }
}
