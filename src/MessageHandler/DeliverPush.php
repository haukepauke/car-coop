<?php

namespace App\MessageHandler;

use App\Message\Event\PushEvent;
use App\Notification\DeliveryResult;
use App\Notification\NotificationType;
use App\Notification\PushPayload;
use App\Notification\PushRecipientResolver;
use App\Notification\PushTransportInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsMessageHandler(fromTransport: 'push')]
final readonly class DeliverPush
{
    public function __construct(
        private PushRecipientResolver $recipients,
        private Connection $db,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        #[Autowire('%app.push_max_age%')]
        private int $maxAge,
        private ?PushTransportInterface $transport = null,
    ) {}

    public function __invoke(PushEvent $event): void
    {
        // No provider in phase one. Older serialized events also lack freshness metadata.
        if (!$this->transport || !isset($event->occurredAt)) {
            return;
        }
        $expires = $event->occurredAt + $this->maxAge;
        if ($this->clock->now()->getTimestamp() >= $expires) {
            return;
        }

        $type = NotificationType::forEvent($event);
        $target = $type->target($event);

        foreach ($this->recipients->devices($event, $type) as [$device, $carName]) {
            $now = $this->clock->now()->getTimestamp();
            if ($now >= $expires) {
                return;
            }
            $key = [
                'event_id' => $event->eventId,
                'user_id' => $device->user->getId(),
                'installation_id' => $device->installationId,
                'type' => $type->value,
            ];
            try {
                // Commit before network I/O. A crashed worker must never resend an ambiguous claim.
                $this->db->insert('push_delivery', $key + ['created_at' => $now, 'status' => 'claimed']);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            $payload = new PushPayload(
                $event->eventId, $type, $event->occurredAt, $expires, $carName,
                $this->translator->trans($type->value, [], 'push', $device->user->getLocale()),
                $target,
            );
            if ($this->clock->now()->getTimestamp() >= $expires) {
                $this->db->update('push_delivery', ['status' => 'expired'], $key);
                return;
            }
            try {
                $result = $this->transport->send($device, $payload);
            } catch (\Throwable $error) {
                $this->logger->warning('Push outcome unknown', ['event' => $event->eventId, 'error' => $error::class]);
                $result = DeliveryResult::Unknown;
            }
            $this->db->update('push_delivery', ['status' => $result->value], $key);
            if ($result === DeliveryResult::InvalidSubscription) {
                $this->db->update('push_subscription', ['enabled' => 0], [
                    'installation_id' => $device->installationId,
                    'user_id' => $device->user->getId(),
                    'endpoint_hash' => hash('sha256', $device->endpoint),
                ]);
            }
        }
    }
}
