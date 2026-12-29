<?php

namespace App\Message\Event;

use App\Entity\Message;

final class MessagePostedEvent extends PushEvent
{
    public readonly int $messageId;

    public function __construct(Message $message)
    {
        if (!$message->getAuthor() || $message->isBroadcast()) {
            throw new \InvalidArgumentException('Only user posts can trigger a push.');
        }
        parent::__construct($message->getCar(), $message->getAuthor()->getId());
        $this->messageId = $message->getId();
    }
}
