<?php

namespace App\Message\Event;

class SuperAdminBroadcastEvent
{
    /** @param non-empty-list<int>|null $carIds Null targets all boards and, if enabled, all active email recipients. */
    public function __construct(
        private readonly string $subject,
        private readonly string $content,
        private readonly int $authorId,
        private readonly ?array $carIds,
        private readonly bool $sendEmail,
    ) {}

    public function shouldSendEmail(): bool
    {
        return $this->sendEmail;
    }

    public function getCarIds(): ?array
    {
        return $this->carIds;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getAuthorId(): int
    {
        return $this->authorId;
    }
}
