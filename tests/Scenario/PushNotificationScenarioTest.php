<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;
use App\Entity\Message;
use App\Entity\PushPreference;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Entity\UserType;
use App\Message\Event\BookingAddedEvent;
use App\Message\Event\BookingDeletedEvent;
use App\Message\Event\BookingUpdatedEvent;
use App\Message\Event\InvitationAcceptedEvent;
use App\Message\Event\InvitationCreatedEvent;
use App\Message\Event\MessagePostedEvent;
use App\Message\Event\PricePerUnitChangedEvent;
use App\MessageHandler\DeliverPush;
use App\Notification\NotificationType;
use App\Notification\PushPayload;
use App\Notification\PushRecipientResolver;
use App\Notification\PushTransportInterface;
use App\Service\BoardMessageService;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

final class PushNotificationScenarioTest extends ScenarioTestCase
{
    private MockClock $clock;
    private DeliverPush $deliver;
    private RecordingTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new MockClock();
        $this->transport = self::getContainer()->get(PushTransportInterface::class);
        $this->deliver = new DeliverPush(
            new PushRecipientResolver($this->em()), $this->em()->getConnection(), $this->clock,
            self::getContainer()->get('translator'), new NullLogger(), 60, $this->transport,
        );
    }

    private function subscribe(User $user, string $id): void
    {
        $this->em()->persist(new PushSubscription($id, $user, 'web', 'https://example.org/'.$id, 'key', 'secret', hash('sha256', 'https://example.org/'.$id)));
        $this->em()->flush();
    }

    public function testAllDevicesOncePerOccurrenceEvenAcrossGroupsAndRedelivery(): void
    {
        $actor = $this->createUser('actor@example.org');
        [$car, $group] = $this->createCarMembership($actor);
        $member = $this->createUser('member@example.org');
        $group->addUser($member);
        $second = (new UserType())->setName('Second')->setPricePerUnit(1)->addUser($member);
        $car->addUserType($second);
        $this->em()->persist($second);
        $this->subscribe($actor, 'actor');
        $this->subscribe($member, 'phone');
        $this->subscribe($member, 'desktop');

        $event = new BookingUpdatedEvent(5, $car, $actor->getId());
        ($this->deliver)($event);
        ($this->deliver)(unserialize(serialize($event)));
        self::assertEqualsCanonicalizing(['phone', 'desktop'], array_keys($this->transport->sent));
        foreach ($this->transport->sent as $messages) {
            self::assertCount(1, $messages);
            self::assertSame($event->eventId, $messages[0]->id);
            self::assertSame(5, $messages[0]->target['bookingId']);
            self::assertSame('A booking was updated.', $messages[0]->body);
        }
        ($this->deliver)(new BookingUpdatedEvent(5, $car, $actor->getId()));
        self::assertCount(2, $this->transport->sent['phone']);
        self::assertSame(4, $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM push_delivery'));
    }

    public function testGroupEligibilityAtEventAndDeliveryTime(): void
    {
        $actor = $this->createUser('actor@example.org');
        [$car, $group] = $this->createCarMembership($actor);
        $other = (new UserType())->setName('Second')->setPricePerUnit(1);
        $car->addUserType($other);
        $this->em()->persist($other);
        foreach (['stays', 'leaves', 'joins', 'outside', 'muted'] as $name) {
            $users[$name] = $this->createUser($name.'@example.org');
            $other->addUser($users[$name]);
            if (!in_array($name, ['joins', 'outside'], true)) {
                $group->addUser($users[$name]);
            }
            $this->subscribe($users[$name], $name);
        }
        $this->em()->persist(new PushPreference($users['muted'], NotificationType::GroupPriceChanged, false));
        $event = new PricePerUnitChangedEvent($group, 1, 2, $actor->getId());
        $group->removeUser($users['leaves']);
        $group->addUser($users['joins']);
        $this->em()->flush();
        ($this->deliver)($event);
        self::assertSame(['stays'], array_keys($this->transport->sent));
    }

    public function testRevocationAndOtherCarsCannotLeakPushes(): void
    {
        $owner = $this->createUser('owner@example.org');
        [$car, $group] = $this->createCarMembership($owner);
        $other = $this->createUser('other@example.org');
        $this->createCarMembership($other, 'Other car');
        $this->subscribe($other, 'other');
        $member = $this->createUser('member@example.org');
        $group->addUser($member);
        $this->subscribe($member, 'member');
        $event = new BookingUpdatedEvent(1, $car, $owner->getId());
        $group->setActive(false);
        $this->em()->flush();
        ($this->deliver)($event);
        $group->setActive(true);
        $this->em()->flush();
        $newEvent = new BookingUpdatedEvent(1, $car, $owner->getId());
        $this->em()->getConnection()->update('push_subscription', ['enabled' => 0], ['installation_id' => 'member']);
        ($this->deliver)($newEvent);
        self::assertSame([], $this->transport->sent);
        self::assertSame(0, $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM push_delivery'));
    }

    public function testExpiryAndFailedOrOfflineDevicesNeverReplay(): void
    {
        $user = $this->createUser('user@example.org');
        [$car] = $this->createCarMembership($user);
        $this->em()->persist(new PushPreference($user, NotificationType::BookingUpdated, includeOwn: true));
        foreach (['timeout', 'invalid', 'offline', 'online'] as $id) {
            $this->subscribe($user, $id);
        }
        $event = new BookingUpdatedEvent(1, $car, $user->getId());
        ($this->deliver)($event);
        ($this->deliver)($event);
        $db = $this->em()->getConnection();
        self::assertEqualsCanonicalizing(['unknown', 'invalid', 'failed', 'accepted'], $db->fetchFirstColumn('SELECT status FROM push_delivery'));
        self::assertSame(0, $db->fetchOne("SELECT enabled FROM push_subscription WHERE installation_id = 'invalid'"));
        $this->clock->sleep(65);
        ($this->deliver)(new BookingUpdatedEvent(2, $car, $user->getId()));
        self::assertSame(4, array_sum(array_map('count', $this->transport->sent)));
        self::assertSame(0, PushPayload::TTL);
    }

    #[WithEnvironmentVariable('MESSENGER_TRANSPORT_DSN', 'in-memory://')]
    public function testAllTypesAreRoutedAndAdminDeletionStillNotifiesOwner(): void
    {
        $owner = $this->createUser('owner@example.org');
        $actor = $this->createUser('admin@example.org');
        [$car, $group] = $this->createCarMembership($owner);
        $group->addUser($actor);
        $this->subscribe($actor, 'admin');
        $this->subscribe($owner, 'owner');
        $booking = (new Booking())->setCar($car)->setUser($owner)->setTitle('Private booking')
            ->setStartDate(new \DateTime())->setEndDate(new \DateTime('+1 day'));
        $post = (new Message())->setCar($car)->setAuthor($actor)->setContent('Private message');
        $this->em()->persist($post);
        $this->em()->flush();
        $id = $actor->getId();
        $events = [
            new BookingAddedEvent(1, $car, $id),
            new BookingUpdatedEvent(1, $car, $id),
            BookingDeletedEvent::fromBooking($booking, $id),
            new MessagePostedEvent($post),
            new InvitationCreatedEvent(1, $car, $id),
            new InvitationAcceptedEvent($id, $car),
            new PricePerUnitChangedEvent($group, 1, 2, $id),
        ];
        $bus = self::getContainer()->get(MessageBusInterface::class);
        foreach ($events as $event) {
            $bus->dispatch($event);
        }
        self::assertCount(6, self::getContainer()->get('messenger.transport.async')->getSent());
        $queued = self::getContainer()->get('messenger.transport.push')->getSent();
        self::assertCount(7, $queued);
        foreach ($queued as $envelope) {
            $bus->dispatch($envelope->with(new ReceivedStamp('push')));
        }
        self::assertSame(1, $this->em()->getRepository(Message::class)->count([]));
        self::assertSame(['owner'], array_keys($this->transport->sent));
        self::assertSame(NotificationType::cases(), array_column($this->transport->sent['owner'], 'type'));
        self::assertStringNotContainsString('Private', json_encode($this->transport->sent));
    }

    public function testOnlyExplicitUserPostsAreRoutedAndPushDoesNotCreateAnotherBoardMessage(): void
    {
        $author = $this->createUser('author@example.org');
        [$car] = $this->createCarMembership($author);
        $board = self::getContainer()->get(BoardMessageService::class);
        $board->createSystemMessage($car, 'board_system.booking_added');
        $queue = self::getContainer()->get('messenger.transport.push');
        self::assertCount(0, $queue->getSent());
        $post = (new Message())->setCar($car)->setAuthor($author)->setContent('Private message');
        $board->post($post);
        self::assertCount(1, $queue->getSent());
        $event = $queue->getSent()[0]->getMessage();
        self::assertInstanceOf(MessagePostedEvent::class, $event);
        self::assertSame($post->getId(), $event->messageId);
        self::assertStringNotContainsString('Private message', serialize($event));
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $bus->dispatch(new BookingUpdatedEvent(123, $car, $author->getId()), [new ReceivedStamp('push')]);
        self::assertSame(2, $this->em()->getRepository(Message::class)->count([]));
        $this->expectException(\InvalidArgumentException::class);
        new MessagePostedEvent($post->setIsBroadcast(true));
    }
}
