<?php

namespace App\Tests\Scenario;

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
}
