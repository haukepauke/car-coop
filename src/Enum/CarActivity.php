<?php

namespace App\Enum;

enum CarActivity: string
{
    case TripCreated = 'trip_created';
    case TripUpdated = 'trip_updated';
    case ExpenseCreated = 'expense_created';
    case ExpenseUpdated = 'expense_updated';
    case PaymentCreated = 'payment_created';
    case BookingCreated = 'booking_created';
    case BookingUpdated = 'booking_updated';
    case MessagePosted = 'message_posted';
    case HandbookUpdated = 'handbook_updated';
    case MemberJoined = 'member_joined';
    case SettingsUpdated = 'settings_updated';
}
