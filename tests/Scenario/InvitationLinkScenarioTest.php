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

    /**
     * The copied link and the invitation email are absolute URLs built from the request's Host. With TRUSTED_HOSTS set
     * (the test environment trusts only localhost), a request carrying another Host is refused before any link renders.
     */
    public function testAForgedHostNeverShowsUpInTheCopiedLink(): void
    {
        [$admin] = $this->carWithPendingInvitation();
        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/user/list', server: ['HTTP_HOST' => 'evil.example']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->client->getCrawler()->filterXPath('//input[@data-clipboard-target="source"]')->count());
    }

    public function testAForgedHostSendsNoInvitationEmail(): void
    {
        [$admin] = $this->carWithPendingInvitation();
        $this->client->loginUser($admin);
        $page = $this->client->request('GET', '/admin/user/invite');
        $form = $page->filterXPath('//form[.//select]')->form();

        $form['form[entries][0][email]'] = 'forged-host@test.local';
        // a relative path, so the browser sends the forged Host instead of the one in the form's absolute action
        $this->client->request('POST', (string) parse_url($form->getUri(), PHP_URL_PATH), $form->getPhpValues(), server: ['HTTP_HOST' => 'evil.example']);

        self::assertResponseStatusCodeSame(400);
        self::assertEmailCount(0);
    }

    /** The control for the two above: the trusted host still gets its link, under that host. */
    public function testTheTrustedHostStillGetsTheLinkUnderItsOwnName(): void
    {
        [$admin] = $this->carWithPendingInvitation();
        $this->client->loginUser($admin);

        $page = $this->client->request('GET', '/admin/user/list');

        self::assertResponseIsSuccessful();
        self::assertSame(
            'http://localhost/register/invited/'.self::HASH,
            (string) $page->filterXPath('//input[@data-clipboard-target="source"]')->attr('value')
        );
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
