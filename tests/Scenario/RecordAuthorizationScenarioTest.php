<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;
use App\Entity\Expense;
use App\Entity\Payment;
use App\Entity\Trip;
use App\Message\Event\BookingDeletedEvent;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;

final class RecordAuthorizationScenarioTest extends ScenarioTestCase
{
    private function records(): array
    {
        $owner = $this->createUser('owner@test.local');
        $recipient = $this->createUser('recipient@test.local');
        $member = $this->createUser('member@test.local');
        [$car, $group] = $this->createCarMembership($owner);
        $group->addUser($member)->addUser($recipient);
        $records = [
            'bookings' => (new Booking())->setCar($car)->setUser($owner)->setEditor($owner)
                ->setStartDate(new \DateTime('+2 days'))->setEndDate(new \DateTime('+3 days'))
                ->setTitle('Reservation')->setStatus('fixed'),
            'expenses' => (new Expense())->setCar($car)->setUser($owner)->setEditor($owner)
                ->setName('Parking')->setType('other')->setDate(new \DateTime())->setAmount(10),
            'payments' => (new Payment())->setCar($car)->setFromUser($owner)->setToUser($recipient)
                ->setType('cash')->setDate(new \DateTime())->setAmount(20),
            'trips' => (new Trip())->setCar($car)->addUser($owner)->setEditor($owner)
                ->setStartDate(new \DateTime('-2 days'))->setEndDate(new \DateTime('-1 day'))
                ->setStartMileage(9900)->setEndMileage(10000)->setType('other'),
        ];
        foreach ($records as $record) {
            $this->em()->persist($record);
        }
        $this->em()->flush();

        return $records;
    }

    public function testUnrelatedMemberCannotEditOrDeleteRecordsViaApiOrWeb(): void
    {
        $records = $this->records();
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'member@test.local', 'password' => 'ScenarioPass123!']);
        self::assertResponseIsSuccessful();
        $auth = ['HTTP_AUTHORIZATION' => 'Bearer '.json_decode($this->client->getResponse()->getContent(), true)['token']];
        foreach ($records as $name => $record) {
            $path = '/api/'.$name.'/'.$record->getId();
            $this->client->request('GET', $path, [], [], $auth);
            self::assertResponseIsSuccessful();
            $this->client->jsonRequest('PUT', $path, ['comment' => 'modified'], $auth);
            self::assertResponseStatusCodeSame(403);
            $this->client->request('DELETE', $path, [], [], $auth);
            self::assertResponseStatusCodeSame(403);
            self::assertNotNull($this->em()->find($record::class, $record->getId()));
        }

        $this->client->loginUser($this->reloadUser('member@test.local'));
        foreach ($records as $name => $record) {
            $this->client->request('POST', '/admin/'.rtrim($name, 's').'/edit/'.$record->getId());
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('POST', '/admin/trip/split/'.$records['trips']->getId());
        self::assertResponseStatusCodeSame(403);
    }

    #[WithEnvironmentVariable('MESSENGER_TRANSPORT_DSN', 'in-memory://')]
    public function testCalDavBookingDeletionRequiresOwner(): void
    {
        $booking = $this->records()['bookings'];
        foreach (['member@test.local' => 403, 'owner@test.local' => 204] as $email => $expected) {
            $path = '/caldav/calendars/'.rawurlencode($email).'/car-'.$booking->getCar()->getId().'/booking-'.$booking->getId().'.ics';
            $headers = ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode($email.':ScenarioPass123!')];
            if ($expected === 403) {
                $this->client->request('GET', $path, [], [], $headers);
                self::assertResponseIsSuccessful();
                $calendar = $this->client->getResponse()->getContent();
                $this->client->request('PUT', $path, [], [], $headers + ['CONTENT_TYPE' => 'text/calendar'], $calendar);
                self::assertResponseStatusCodeSame(403);
            }
            $this->client->request('DELETE', $path, [], [], $headers);
            self::assertResponseStatusCodeSame($expected);
            $sent = self::getContainer()->get('messenger.transport.async')->getSent();
            self::assertCount($expected === 204 ? 1 : 0, $sent);
            $this->em()->clear();
            self::assertSame($expected === 204, $this->em()->find(Booking::class, $booking->getId()) === null);
        }
        $event = $sent[0]->getMessage();
        self::assertInstanceOf(BookingDeletedEvent::class, $event);
        self::assertSame($booking->getCar()->getId(), $event->getCarId());
        self::assertSame('Reservation', $event->getTitle());
    }
}
