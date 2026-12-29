<?php

namespace App\Service;

use App\Entity\Car;
use App\Entity\Message;
use App\Message\Event\MessagePostedEvent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

class BoardMessageService
{
    public function __construct(private EntityManagerInterface $em, private MessageBusInterface $bus) {}

    public function post(Message $message): void
    {
        $this->em->wrapInTransaction(function () use ($message) {
            $this->em->persist($message);
            $this->em->flush();
            $this->bus->dispatch(new MessagePostedEvent($message));
        });
    }

    /**
     * @param array<string, string> $params HTML-escaped plain-text values keyed by %placeholder%
     */
    public function createSystemMessage(Car $car, string $translationKey, array $params = []): void
    {
        $message = new Message();
        $message->setCar($car);
        $message->setContent(json_encode(['key' => $translationKey, 'params' => $params]));
        // author stays null — marks this as a system-generated message

        $this->em->persist($message);
        $this->em->flush();
    }
}
