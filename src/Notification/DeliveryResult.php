<?php

namespace App\Notification;

enum DeliveryResult: string
{
    case Accepted = 'accepted';
    case InvalidSubscription = 'invalid';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
