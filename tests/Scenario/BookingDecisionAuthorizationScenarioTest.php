<?php

namespace App\Tests\Scenario;

use App\Entity\Booking;
use App\Entity\Car;
use App\Entity\User;
use App\Entity\UserType;

/** Who may decide a booking request: only an admin of that booking's car, once, with the page's token. */
final class BookingDecisionAuthorizationScenarioTest extends ScenarioTestCase
{
    /** @return array{0: User, 1: Booking} owner of an approval car and one open request on it */
    private function openRequest(): array
    {
        $owner = $this->createUser('owner@test.local', name: 'Owner');
        [$car] = $this->createCarMembership($owner);
        $member = $this->createUser('member@test.local', name: 'Member');
        $group = (new UserType())->setName('Friends')->setPricePerUnit(0.3);
        $car->addUserType($group);
        $group->addUser($member);
        $this->em()->persist($group);
        $car->setBookingApproval(true);
        $b = new Booking();
        $b->setCar($car);
        $b->setUser($member);
        $b->setEditor($member);
        $b->setStatus('requested');
        $b->setTitle('Trip');
        $b->setStartDate(new \DateTime('+30 days 00:00:00'));
        $b->setEndDate(new \DateTime('+30 days 23:59:59'));
        $this->em()->persist($b);
        $this->em()->flush();

        return [$owner, $b];
    }

    private function token(int $id, string $action): string
    {
        $crawler = $this->client->request('GET', '/admin/booking');
        $node = $crawler->filterXPath(sprintf('//form[@action="/admin/booking/%d/%s"]//input[@name="_token"]', $id, $action));

        return $node->count() ? (string) $node->attr('value') : 'no-token-on-the-page';
    }

    private function statusOf(int $id): string
    {
        $this->em()->clear();

        return $this->em()->getRepository(Booking::class)->find($id)->getStatus();
    }

    public function testAdminOfAnotherCarCannotDecide(): void
    {
        [, $b] = $this->openRequest();
        $otherAdmin = $this->createUser('other@test.local', name: 'Other');
        $this->createCarMembership($otherAdmin, 'Other Car');
        $this->client->loginUser($otherAdmin);
        $id = $b->getId();
        foreach (['approve', 'decline'] as $action) {
            $token = $this->token($id, $action);
            $this->client->request('POST', "/admin/booking/$id/$action", ['_token' => $token]);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame('requested', $this->statusOf($id));
    }

    public function testUserWithoutACarCannotDecide(): void
    {
        [, $b] = $this->openRequest();
        $this->client->loginUser($this->createUser('nobody@test.local', name: 'Nobody'));
        $id = $b->getId();
        $this->client->request('POST', "/admin/booking/$id/approve", ['_token' => 'whatever']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('requested', $this->statusOf($id));
    }

    public function testAnAlreadyDecidedRequestIsNotChangedByAStalePage(): void
    {
        [$owner, $b] = $this->openRequest();
        $this->client->loginUser($owner);
        $id = $b->getId();
        $approve = $this->token($id, 'approve');
        $decline = $this->token($id, 'decline');

        $this->client->request('POST', "/admin/booking/$id/approve", ['_token' => $approve]);
        self::assertSame('fixed', $this->statusOf($id));

        $this->client->request('POST', "/admin/booking/$id/decline", ['_token' => $decline, 'note' => 'too late']);
        $this->em()->clear();
        $after = $this->em()->getRepository(Booking::class)->find($id);
        self::assertSame('fixed', $after->getStatus());
        self::assertNull($after->getDecisionNote());
    }
}
