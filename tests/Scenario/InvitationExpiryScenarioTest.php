<?php

namespace App\Tests\Scenario;

use App\Entity\Invitation;

/**
 * An invitation link opens registration (and acceptance) for a year from when it was created or last resent.
 */
class InvitationExpiryScenarioTest extends ScenarioTestCase
{
    public function testStaleInvitationCannotStillBeUsed(): void
    {
        $inviter = $this->createUser('expiry-inviter@test.local', name: 'Inviter');
        [, $group] = $this->createCarMembership($inviter, 'Expiry Car');
        $invitation = $this->createInvitation($inviter, $group, 'expiry-old-invitee@test.local', 'expiry-stale-invite-hash');
        $invitation->setCreatedAt(new \DateTimeImmutable('-400 days'));
        $this->em()->flush();

        $this->client->request('GET', '/register/invited/expiry-stale-invite-hash');

        self::assertFalse(
            $this->client->getResponse()->isSuccessful(),
            'an invitation created more than a year ago should no longer open the registration form'
        );
    }

    public function testStaleInvitationCannotBeAccepted(): void
    {
        $inviter = $this->createUser('expiry-inviter2@test.local', name: 'Inviter');
        [$car, $group] = $this->createCarMembership($inviter, 'Expiry Car');
        $invitee = $this->createUser('expiry-old-member@test.local', name: 'Invitee');
        $invitation = $this->createInvitation($inviter, $group, 'expiry-old-member@test.local', 'expiry-stale-accept-hash');
        $invitation->setCreatedAt(new \DateTimeImmutable('-400 days'));
        $this->em()->flush();
        $this->client->loginUser($invitee);

        $this->client->request('GET', '/invite/accept/expiry-stale-accept-hash');

        $carId = $car->getId();
        $this->em()->clear();
        $invitee = $this->reloadUser('expiry-old-member@test.local');
        $car = $this->em()->find(\App\Entity\Car::class, $carId);
        self::assertFalse($car->hasUser($invitee), 'an expired invitation must not add the account to the car');
    }

    public function testInvitationInsideItsYearStillOpensRegistration(): void
    {
        $inviter = $this->createUser('expiry-inviter3@test.local', name: 'Inviter');
        [, $group] = $this->createCarMembership($inviter, 'Expiry Car');
        $invitation = $this->createInvitation($inviter, $group, 'expiry-recent-invitee@test.local', 'expiry-recent-invite-hash');
        $invitation->setCreatedAt(new \DateTimeImmutable('-360 days'));
        $this->em()->flush();

        $this->client->request('GET', '/register/invited/expiry-recent-invite-hash');

        self::assertResponseIsSuccessful();
    }

    public function testAnInvitationOneYearAndADayOldSendsTheVisitorHome(): void
    {
        $inviter = $this->createUser('expiry-inviter4@test.local', name: 'Inviter');
        [, $group] = $this->createCarMembership($inviter, 'Expiry Car');
        $invitation = $this->createInvitation($inviter, $group, 'expiry-edge-invitee@test.local', 'expiry-edge-invite-hash');
        $invitation->setCreatedAt(new \DateTimeImmutable('-366 days'));
        $this->em()->flush();

        $this->client->request('GET', '/register/invited/expiry-edge-invite-hash');

        self::assertResponseRedirects('/', null, 'a link just past its year should send the visitor home with the not-found message');
    }

    public function testAnExpiredInvitationDoesNotBlockANewOneToTheSameAddress(): void
    {
        $admin = $this->createUser('expiry-admin@test.local', name: 'Admin');
        [, $group] = $this->createCarMembership($admin, 'Expiry Car');
        $this->createInvitation($admin, $group, 'expiry-again@test.local', 'expiry-again-old-hash')
            ->setCreatedAt(new \DateTimeImmutable('-400 days'));
        $this->em()->flush();
        $this->client->loginUser($admin);

        $page = $this->client->request('GET', '/admin/user/invite');
        $form = $page->filterXPath('//form[.//select]')->form();
        $this->client->submit($form, ['form[entries][0][email]' => 'expiry-again@test.local']);

        self::assertResponseRedirects();
        self::assertSame(
            2,
            $this->em()->getRepository(Invitation::class)->count(['email' => 'expiry-again@test.local']),
            'an invitation past its year is not pending, so it must not stop a new one to the same address'
        );
    }

    public function testAnExpiredInvitationIsNotListedAsPending(): void
    {
        $admin = $this->createUser('expiry-admin2@test.local', name: 'Admin');
        [, $group] = $this->createCarMembership($admin, 'Expiry Car');
        $this->createInvitation($admin, $group, 'expiry-listed-old@test.local', 'expiry-listed-old-hash')
            ->setCreatedAt(new \DateTimeImmutable('-400 days'));
        $this->createInvitation($admin, $group, 'expiry-listed-new@test.local', 'expiry-listed-new-hash');
        $this->em()->flush();
        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/user/list');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('expiry-listed-new@test.local', $html, 'control: a live invitation is listed');
        self::assertStringNotContainsString('expiry-listed-old@test.local', $html, 'an invitation past its year is not pending');
    }
}
