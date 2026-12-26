<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;
use App\Entity\Car;
use App\Entity\User;
use App\Entity\UserType;

/**
 * RED TESTS ONLY (written 2026-12-15, nothing implemented yet): owner approval, see
 * docs/design/owner-approval-and-blackouts.md section 1.
 *
 * Interface these tests pin down (the build must provide exactly this, or change the tests with a reason):
 *  - Car::setBookingApproval(bool), default false
 *  - Booking status values 'requested' and 'declined'; Booking::getDecisionNote()
 *  - POST /admin/booking/{id}/approve and POST /admin/booking/{id}/decline (field `note`, optional),
 *    both admin-only, CSRF token id 'booking_decision_<id>'
 *  - class constraint BookingSlotFree: a non-admin booking that overlaps a requested/fixed booking is refused
 *    when approval is on (maybe and declined do not block; admins exempt; off = unchanged warn-only)
 */
final class BookingApprovalScenarioTest extends ScenarioTestCase
{
    private const PASSWORD = 'ScenarioPass123!';

    /** @return array{0: User, 1: User, 2: User, 3: Car} owner (admin), member, second member, the car */
    private function carWithApproval(bool $approval = true): array
    {
        $owner = $this->createUser('owner@test.local', name: 'Owner');
        [$car] = $this->createCarMembership($owner);
        $members = [];
        foreach (['member@test.local' => 'Member', 'member2@test.local' => 'Member Two'] as $email => $name) {
            $m = $this->createUser($email, name: $name);
            $group = new UserType();
            $car->addUserType($group);
            $group->setName('Friends '.$name);
            $group->setPricePerUnit(0.30);
            $group->setAdmin(false);
            $group->addUser($m);
            $this->em()->persist($group);
            $members[] = $m;
        }
        $car->setBookingApproval($approval);
        $this->em()->flush();

        return [$owner, $members[0], $members[1], $car];
    }

    private function submitBooking(string $email, string $from, string $to, string $status = 'fixed'): void
    {
        $this->loginThroughForm($email, self::PASSWORD);
        $this->followRedirectChain();
        $user = $this->reloadUser($email);
        $crawler = $this->client->request('GET', '/admin/booking/new');
        $form = $crawler->filterXPath('//form')->form([
            'booking_form[startDate]' => (new \DateTimeImmutable($from))->format('Y-m-d\TH:i'),
            'booking_form[endDate]' => (new \DateTimeImmutable($to))->format('Y-m-d\TH:i'),
            'booking_form[title]' => 'Approval test',
            'booking_form[status]' => $status,
            'booking_form[user]' => (string) $user->getId(),
        ]);
        $this->client->submit($form);
    }

    private function onlyBooking(): Booking
    {
        $this->em()->clear();
        $all = $this->em()->getRepository(Booking::class)->findAll();
        self::assertCount(1, $all);

        return $all[0];
    }

    public function testMemberBookingStartsAsRequestedEvenIfFixedIsSubmitted(): void
    {
        $this->carWithApproval();
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00', 'fixed');

        self::assertSame('requested', $this->onlyBooking()->getStatus());
    }

    public function testAdminBookingIsFixedAtOnce(): void
    {
        $this->carWithApproval();
        $this->submitBooking('owner@test.local', '+10 days 10:00', '+10 days 12:00', 'fixed');

        self::assertSame('fixed', $this->onlyBooking()->getStatus());
    }

    public function testApprovalOffLeavesBookingsAlone(): void
    {
        $this->carWithApproval(false);
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00', 'fixed');

        self::assertSame('fixed', $this->onlyBooking()->getStatus());
    }

    public function testSecondRequestOnTheSameSlotIsRefused(): void
    {
        $this->carWithApproval();
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00');
        $this->client->getCookieJar()->clear();
        $this->submitBooking('member2@test.local', '+10 days 11:00', '+10 days 13:00');

        self::assertSame(1, $this->em()->getRepository(Booking::class)->count([]));
    }

    public function testDeclineFreesTheSlotAndKeepsTheNote(): void
    {
        [$owner, $member, $member2] = $this->carWithApproval();
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00');
        $id = $this->onlyBooking()->getId();

        $this->client->loginUser($owner);
        $this->client->request('POST', "/admin/booking/$id/decline", [
            '_token' => $this->decisionToken($id, 'decline'),
            'note' => 'Car is at the garage',
        ]);
        $this->em()->clear();
        $declined = $this->em()->find(Booking::class, $id);
        self::assertSame('declined', $declined->getStatus());
        self::assertSame('Car is at the garage', $declined->getDecisionNote());

        $this->client->getCookieJar()->clear();
        $this->submitBooking('member2@test.local', '+10 days 10:00', '+10 days 12:00');
        self::assertSame(2, $this->em()->getRepository(Booking::class)->count([]));
    }

    public function testDeclineNoteIsOptional(): void
    {
        [$owner] = $this->carWithApproval();
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00');
        $id = $this->onlyBooking()->getId();

        $this->client->loginUser($owner);
        $this->client->request('POST', "/admin/booking/$id/decline", ['_token' => $this->decisionToken($id, 'decline')]);

        $this->em()->clear();
        self::assertSame('declined', $this->em()->find(Booking::class, $id)->getStatus());
    }

    public function testAdminApprovesARequest(): void
    {
        [$owner] = $this->carWithApproval();
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00');
        $id = $this->onlyBooking()->getId();

        $this->client->loginUser($owner);
        $this->client->request('POST', "/admin/booking/$id/approve", ['_token' => $this->decisionToken($id)]);

        $this->em()->clear();
        self::assertSame('fixed', $this->em()->find(Booking::class, $id)->getStatus());
    }

    public function testMemberCannotApproveOwnRequestAndDecisionNeedsCsrf(): void
    {
        [$owner, $member] = $this->carWithApproval();
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00');
        $id = $this->onlyBooking()->getId();

        $this->client->loginUser($owner);
        $ownerToken = $this->decisionToken($id);
        $this->client->loginUser($member);
        $this->client->request('POST', "/admin/booking/$id/approve", ['_token' => $ownerToken]);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($owner);
        $this->client->request('POST', "/admin/booking/$id/approve", ['_token' => 'wrong']);
        self::assertResponseStatusCodeSame(403);

        $this->em()->clear();
        self::assertSame('requested', $this->em()->find(Booking::class, $id)->getStatus());
    }

    public function testMemberEditingAnApprovedBookingSendsItBackToRequested(): void
    {
        $this->carWithApproval();
        $this->submitBooking('member@test.local', '+10 days 10:00', '+10 days 12:00');
        $booking = $this->onlyBooking();
        $booking->setStatus('fixed');
        $this->em()->flush();
        $id = $booking->getId();

        $crawler = $this->client->request('GET', "/admin/booking/edit/$id");
        $form = $crawler->filterXPath('//form')->form([
            'booking_form[endDate]' => (new \DateTimeImmutable('+10 days 14:00'))->format('Y-m-d\TH:i'),
        ]);
        $this->client->submit($form);

        $this->em()->clear();
        self::assertSame('requested', $this->em()->find(Booking::class, $id)->getStatus());
    }

    /** The CSRF token of the decision forms in the Requests panel; the current user must be an admin of the car. */
    private function decisionToken(int $id, string $action = 'approve'): string
    {
        $crawler = $this->client->request('GET', '/admin/booking');
        $node = $crawler->filterXPath(sprintf('//form[@action="/admin/booking/%d/%s"]//input[@name="_token"]', $id, $action));

        return $node->count() ? (string) $node->attr('value') : 'no-token-on-the-page';
    }
}
