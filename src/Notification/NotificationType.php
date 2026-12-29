<?php

namespace App\Notification;

use App\Message\Event\BookingAddedEvent;
use App\Message\Event\BookingDeletedEvent;
use App\Message\Event\BookingUpdatedEvent;
use App\Message\Event\InvitationAcceptedEvent;
use App\Message\Event\InvitationCreatedEvent;
use App\Message\Event\MessagePostedEvent;
use App\Message\Event\PricePerUnitChangedEvent;
use App\Message\Event\PushEvent;

enum NotificationType: string
{
    case BookingCreated = 'booking.created';
    case BookingUpdated = 'booking.updated';
    case BookingDeleted = 'booking.deleted';
    case MessagePosted = 'message.posted';
    case InvitationCreated = 'invitation.created';
    case InvitationAccepted = 'invitation.accepted';
    case GroupPriceChanged = 'group.price_changed';

    public static function forEvent(PushEvent $event): self
    {
        return match ($event::class) {
            BookingAddedEvent::class => self::BookingCreated,
            BookingUpdatedEvent::class => self::BookingUpdated,
            BookingDeletedEvent::class => self::BookingDeleted,
            MessagePostedEvent::class => self::MessagePosted,
            InvitationCreatedEvent::class => self::InvitationCreated,
            InvitationAcceptedEvent::class => self::InvitationAccepted,
            PricePerUnitChangedEvent::class => self::GroupPriceChanged,
        };
    }

    public function target(PushEvent $event): array
    {
        $target = ['screen' => $this->screen(), 'carId' => $event->scopeCarId];
        if ($event instanceof BookingAddedEvent || $event instanceof BookingUpdatedEvent) {
            $target['bookingId'] = $event->getBookingId();
        } elseif ($event instanceof MessagePostedEvent) {
            $target['messageId'] = $event->messageId;
        } elseif ($event->groupId !== null) {
            $target['groupId'] = $event->groupId;
        }

        return $target;
    }

    private function screen(): string
    {
        return match ($this) {
            self::BookingCreated, self::BookingUpdated => 'booking',
            self::BookingDeleted => 'calendar',
            self::MessagePosted => 'board',
            self::InvitationCreated, self::InvitationAccepted => 'members',
            self::GroupPriceChanged => 'pricing',
        };
    }
}
