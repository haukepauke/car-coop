<?php

namespace App\Tests\Scenario;

use App\Entity\User;
use App\Entity\UserType;

/**
 * A pending invitation's link can be copied from the users list, so an invitation works even when no mail goes out.
 * The link carries the invitation hash, so only the inviter and the car's admins see it, never other members.
 */
final class InvitationLinkScenarioTest extends ScenarioTestCase
{
    private const HASH = 'copy-link-invitation-hash-0123456789';

    public function testTheInviterSeesTheInvitationLink(): void
    {
        [$admin] = $this->carWithPendingInvitation();
        $this->client->loginUser($admin);

        $page = $this->client->request('GET', '/admin/user/list');

        self::assertResponseIsSuccessful();
        $link = $page->filterXPath('//input[@data-clipboard-target="source"]');
        self::assertSame(1, $link->count(), 'the pending invitation offers its link to copy');
        self::assertStringEndsWith('/register/invited/'.self::HASH, (string) $link->attr('value'));
        self::assertMatchesRegularExpression('#^https?://#', (string) $link->attr('value'), 'an absolute link, ready to paste');
    }

    public function testAnotherAdminOfTheCarSeesTheInvitationLink(): void
    {
        [, $crew] = $this->carWithPendingInvitation();
        $coAdmin = $this->createUser('copy-coadmin@test.local');
        $crew->addUser($coAdmin);
        $this->em()->flush();
        $this->client->loginUser($coAdmin);

        $this->client->request('GET', '/admin/user/list');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/register/invited/'.self::HASH, (string) $this->client->getResponse()->getContent());
    }

    public function testAMemberWhoIsNotTheInviterNeverSeesTheLink(): void
    {
        [, , $friends] = $this->carWithPendingInvitation();
        $member = $this->createUser('copy-member@test.local');
        $friends->addUser($member);
        $this->em()->flush();
        $this->client->loginUser($member);

        $this->client->request('GET', '/admin/user/list');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('copy-invitee@test.local', $html, 'control: the member still sees the pending invitation');
        self::assertStringNotContainsString(self::HASH, $html, 'the invitation hash is a credential: not for other members');
    }

    /** @return array{User, UserType, UserType} the admin (inviter), the admin group, and a plain member group */
    private function carWithPendingInvitation(): array
    {
        $admin = $this->createUser('copy-admin@test.local');
        [$car, $crew] = $this->createCarMembership($admin, 'Copy Link Car');
        $friends = (new UserType())->setName('Friends')->setPricePerUnit(0.20);
        $car->addUserType($friends);
        $this->em()->persist($friends);
        $this->em()->flush();
        $this->createInvitation($admin, $friends, 'copy-invitee@test.local', self::HASH);

        return [$admin, $crew, $friends];
    }
}
