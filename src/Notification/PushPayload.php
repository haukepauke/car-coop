<?php

namespace App\Notification;

final readonly class PushPayload
{
    public const TTL = 0;

    public function __construct(
        public string $id,
        public NotificationType $type,
        public int $createdAt,
        public int $expiresAt,
        public string $title,
        public string $body,
        public array $target,
    ) {}
}
