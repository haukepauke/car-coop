<?php

namespace App\Validator;

use App\Entity\Booking;
use App\Entity\User;
use App\Repository\CarBlackoutRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class BookingNotInBlackoutValidator extends ConstraintValidator
{
    public function __construct(
        private readonly CarBlackoutRepository $blackouts,
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function validate($booking, Constraint $constraint): void
    {
        assert($constraint instanceof BookingNotInBlackout);

        if (!$booking instanceof Booking) {
            throw new UnexpectedValueException($booking, Booking::class);
        }

        $car = $booking->getCar();
        $start = $booking->getStartDate();
        $end = $booking->getEndDate();
        if (null === $car || null === $start || null === $end) {
            return; // the other constraints report the missing fields
        }

        // An existing booking whose dates did not change is not re-checked: a blackout never touches what was booked before it.
        if (null !== $booking->getId()) {
            $original = $this->em->getUnitOfWork()->getOriginalEntityData($booking);
            if (($original['startDate'] ?? null) == $start && ($original['endDate'] ?? null) == $end) {
                return;
            }
        }

        // The acting user decides, not the booking's owner field: an admin booking for someone else is still an admin.
        $actor = $this->security->getUser();
        if ($actor instanceof User && $car->isAdminUser($actor)) {
            return;
        }

        $hits = $this->blackouts->findOverlapping($car, $start, $end);
        if ([] === $hits) {
            return;
        }

        $reason = $hits[0]->getReason();
        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ reason }}', null !== $reason ? ': '.$reason : '')
            ->atPath('startDate')
            ->addViolation();
    }
}
