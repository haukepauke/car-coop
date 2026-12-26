<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * With owner approval on, a member's booking must not overlap a requested or approved booking of the car
 * (admins may; without approval nothing changes: overlaps only warn).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class BookingSlotFree extends Constraint
{
    public string $message = 'booking.slot_taken';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
