<?php

namespace App\Tests\Scenario;

use App\Entity\PushSubscription;
use App\Notification\DeliveryResult;
use App\Notification\PushPayload;
use App\Notification\PushTransportInterface;

final class RecordingTransport implements PushTransportInterface
{
    public array $sent = [];

    public function send(PushSubscription $device, PushPayload $payload): DeliveryResult
    {
        $this->sent[$device->installationId][] = $payload;
        return match ($device->installationId) {
            'timeout' => throw new \RuntimeException(),
            'invalid' => DeliveryResult::InvalidSubscription,
            'offline' => DeliveryResult::Failed,
            default => DeliveryResult::Accepted,
        };
    }
}
