<?php

namespace App\Validator;

use App\Entity\Booking;
use App\Entity\User;
use App\Service\BookingAvailability;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class BookingNotInBlackoutValidator extends ConstraintValidator
{
    public function __construct(
        private readonly BookingAvailability $availability,
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
        private readonly RequestStack $requestStack,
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

        // The acting user decides, not the booking's owner field: an admin booking for someone else is still an admin.
        $actor = $this->security->getUser();
        if (!$actor instanceof User) {
            return;
        }

        $blocking = $this->availability->blockingBlackout($actor, $car, $start, $end, $this->persistedInterval($booking));
        if (null === $blocking) {
            return;
        }

        $reason = $blocking->getReason();
        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ reason }}', null !== $reason ? ': '.$reason : '')
            ->atPath('startDate')
            ->addViolation();
    }

    /**
     * The dates of the booking as persisted (what an edit is compared against), or null for a new booking.
     * Not the possibly half-deserialized object: API Platform may hand over a replacement object without the original
     * Doctrine data, so the stored row for the booking being updated is read directly.
     *
     * @return array{0: \DateTimeInterface, 1: \DateTimeInterface}|null
     */
    private function persistedInterval(Booking $booking): ?array
    {
        $id = $booking->getId();
        if (null !== $id) {
            $original = $this->em->getUnitOfWork()->getOriginalEntityData($booking);
            if (($original['startDate'] ?? null) instanceof \DateTimeInterface && ($original['endDate'] ?? null) instanceof \DateTimeInterface) {
                return [$original['startDate'], $original['endDate']];
            }
        }

        $id ??= $this->requestedBookingId();
        if (null === $id) {
            return null;
        }
        $row = $this->em->getConnection()->fetchAssociative('SELECT start_date, end_date FROM booking WHERE id = ?', [$id]);

        return false === $row ? null : [new \DateTime($row['start_date']), new \DateTime($row['end_date'])];
    }

    /** The booking id of an update request (PUT/PATCH /api/bookings/{id}), when the object itself carries none. */
    private function requestedBookingId(): ?int
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !in_array($request->getMethod(), ['PUT', 'PATCH'], true)) {
            return null;
        }
        $id = $request->attributes->get('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
