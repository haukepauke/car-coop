<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * A booking by a member must not overlap a blackout of the car. Car admins may book through
 * (their own use of the car); existing bookings are never touched by a blackout.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class BookingNotInBlackout extends Constraint
{
    public string $message = 'booking.not_available';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
