<?php

namespace App\Tests\Scenario;

use App\Entity\Invitation;
use App\Service\RefreshTokenService;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountSecurityScenarioTest extends ScenarioTestCase
{
    private function requestChange(string $email, string $password = 'ScenarioPass123!'): void
    {
        $page = $this->client->request('GET', '/admin/user/edit');
        $this->client->submit($page->filterXPath('//form[.//input[@name="user_form[email]"]]')->form(), [
            'user_form[email]' => $email,
            'user_form[currentPassword]' => $password,
        ]);
    }

    private function confirmationLink(): string
    {
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'to', 'new@test.local');
        return trim(explode("\n\n", $email->getTextBody())[1]);
    }

    public function testEmailChangeRequiresPasswordAndOneTimeMailboxConfirmation(): void
    {
        $user = $this->createUser('old@test.local');
        $this->createCarMembership($user);
        $refresh = self::getContainer()->get(RefreshTokenService::class)->create($user)->plainTextToken;
        $this->client->loginUser($user);
        $this->requestChange('new@test.local', 'wrong');
        self::assertEmailCount(0);
        self::assertNull($this->reloadUser('old@test.local')->getPendingEmail());

        $this->requestChange('new@test.local');
        self::assertResponseRedirects('/admin/user/edit');
        $link = $this->confirmationLink();
        self::assertSame('new@test.local', $this->reloadUser('old@test.local')->getPendingEmail());
        $this->client->request('GET', $link.'&tampered=1');
        self::assertResponseStatusCodeSame(400);
        $page = $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->reloadUser('old@test.local')->isVerified());
        $this->client->submit($page->filterXPath('//form')->form());
        self::assertResponseIsSuccessful();
        self::assertEmailAddressContains(self::getMailerMessage(), 'to', 'old@test.local');
        $this->em()->clear();
        $changed = $this->reloadUser('new@test.local');
        self::assertNull($changed->getPendingEmail());
        self::assertTrue($changed->isVerified());
        self::assertSame($user->getId(), $changed->getId());
        self::assertNull(self::getContainer()->get(RefreshTokenService::class)->refresh($refresh));
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(400);
        $this->client->request('GET', '/admin/user/edit');
        self::assertResponseRedirects('/en/login');
    }

    public function testNewRequestInvalidatesPreviousLinkAndRechecksAvailability(): void
    {
        $user = $this->createUser('old@test.local');
        $this->createCarMembership($user);
        $this->client->loginUser($user);
        $this->requestChange('new@test.local');
        $first = $this->confirmationLink();
        $this->requestChange('new@test.local');
        $second = $this->confirmationLink();
        $this->client->request('GET', $first);
        self::assertResponseStatusCodeSame(400);
        $page = $this->client->request('GET', $second);
        $this->createUser('new@test.local');
        $this->client->submit($page->filterXPath('//form')->form());
        self::assertResponseStatusCodeSame(400);
        $this->client->request('GET', '/admin/user/edit');
        self::assertSame($user->getId(), $this->reloadUser('old@test.local')->getId());
    }

    public function testInvitationReclaimsUnverifiedRegistrationWithFreshCredentials(): void
    {
        $owner = $this->createUser('owner@test.local');
        [, $group] = $this->createCarMembership($owner);
        $this->createInvitation($owner, $group, 'invited@test.local', 'claim');
        $unverified = $this->createUser('invited@test.local', 'UntrustedPassword!', false);
        $this->client->request('GET', '/invite/accept/claim');
        self::assertResponseRedirects('/register/invited/claim');
        $page = $this->client->followRedirect();
        $this->ageRegistrationFormSession();
        $form = $page->filterXPath('//form[@data-registration-form]')->form([
            'registration_form[name]' => 'Mail Recipient',
            'registration_form[plainPassword]' => 'MyNewPassword123!',
            'registration_form[agreeTerms]' => 1,
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/car/show');
        $this->em()->clear();
        $user = $this->reloadUser('invited@test.local');
        self::assertSame($unverified->getId(), $user->getId());
        self::assertTrue($user->isVerified());
        self::assertSame('Mail Recipient', $user->getName());
        self::assertTrue($user->getCar()->hasUser($user));
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertFalse($hasher->isPasswordValid($user, 'UntrustedPassword!'));
        self::assertTrue($hasher->isPasswordValid($user, 'MyNewPassword123!'));
        self::assertNull($this->em()->getRepository(Invitation::class)->findOneByHash('claim'));
    }

    public function testAccountEligibilityIsCheckedOnLoginRefreshAndBearerRequests(): void
    {
        $user = $this->createUser('api@test.local');
        $credentials = ['email' => $user->getEmail(), 'password' => 'ScenarioPass123!'];
        $this->client->jsonRequest('POST', '/api/login', $credentials);
        self::assertResponseIsSuccessful();
        $tokens = json_decode($this->client->getResponse()->getContent(), true);
        $this->reloadUser($user->getEmail())->setIsVerified(false);
        $this->em()->flush();
        $this->client->jsonRequest('POST', '/api/login', $credentials);
        self::assertResponseStatusCodeSame(401);
        $this->client->jsonRequest('POST', '/api/token/refresh', ['refresh_token' => $tokens['refresh_token']]);
        self::assertResponseStatusCodeSame(401);
        $auth = ['HTTP_AUTHORIZATION' => 'Bearer '.$tokens['token']];
        $this->client->request('GET', '/api/me', [], [], $auth);
        self::assertResponseStatusCodeSame(401);

        $this->reloadUser($user->getEmail())->setIsVerified(true)->setEmail('changed@test.local');
        $this->em()->flush();
        $this->createUser('api@test.local');
        $this->client->request('GET', '/api/me', [], [], $auth);
        self::assertResponseStatusCodeSame(401);
    }

    public function testPersistedAdminRoleDoesNotAuthorizeServerAccess(): void
    {
        $user = $this->createUser('former-admin@test.local');
        $user->setRoles(['ROLE_ADMIN']);
        $this->em()->flush();
        $this->client->loginUser($user);
        $this->client->request('GET', '/superadmin');
        self::assertResponseStatusCodeSame(403);
    }
}
