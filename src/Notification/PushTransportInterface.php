<?php

namespace App\Notification;

use App\Entity\PushSubscription;

interface PushTransportInterface
{
    /** Send immediately, without buffering or retries. */
    public function send(PushSubscription $device, PushPayload $payload): DeliveryResult;
}
