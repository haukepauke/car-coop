<?php

namespace App\Tests\Scenario;

use App\Entity\User;
use PHPUnit\Framework\Attributes\TestWith;

final class UserProfileScenarioTest extends ScenarioTestCase
{
    public function testNewAccountUsesPaperWithoutChangingExistingPreferences(): void
    {
        $existing = $this->createUser('existing@test.local');
        $existing->setThemePreference('light');
        $existing->setShowWelcomeTour(false);
        $this->em()->flush();
        $this->em()->clear();

        $this->createUser('new@test.local');

        self::assertSame('paper', $this->reloadUser('new@test.local')->getThemePreference());
        $existing = $this->reloadUser('existing@test.local');
        self::assertSame('light', $existing->getThemePreference());
        self::assertFalse($existing->isShowWelcomeTour());
    }

    public function testProfileCanSwitchBetweenAssignedAvatarAndUpload(): void
    {
        $email = 'avatar@test.local';
        $user = $this->createUser($email);
        $this->createCarMembership($user);
        $assigned = $user->getAvatar();
        self::assertContains($assigned, User::AVATARS);

        $this->loginThroughForm($email, 'ScenarioPass123!');
        $this->followRedirectChain();
        $page = $this->client->request('GET', '/admin/user/edit');
        self::assertCount(9, $page->filterXPath('//input[@name="user_form[avatar]"]'));
        self::assertSame($assigned, $page->filterXPath('//input[@type="radio" and @checked]')->attr('value'));

        $form = $page->filterXPath('//form')->form();
        $form['user_form[picture]']->upload(dirname(__DIR__, 2).'/assets/static/paper/tuktuk.png');
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/user/list');
        $user = $this->reloadUser($email);
        self::assertNull($user->getAvatar());
        self::assertNotNull($user->getProfilePicturePath());
        $filename = $user->getProfilePicturePath();
        $path = static::getContainer()->getParameter('car_picture_directory').'/users/'.$filename;
        self::assertFileExists($path);

        try {
            $page = $this->client->request('GET', '/admin/user/edit');
            $this->client->submit($page->filterXPath('//form')->form(['user_form[name]' => 'New name']));
            self::assertResponseRedirects('/admin/user/list');
            self::assertSame($filename, $this->reloadUser($email)->getProfilePicturePath());

            $choice = $assigned === 'teal' ? 'breeze' : 'teal';
            $page = $this->client->request('GET', '/admin/user/edit');
            $this->client->submit($page->filterXPath('//form')->form(['user_form[avatar]' => $choice]));
            self::assertResponseRedirects('/admin/user/list');
            $page = $this->client->followRedirect();
            self::assertSame($choice, $this->reloadUser($email)->getAvatar());
            self::assertNull($this->reloadUser($email)->getProfilePicturePath());
            self::assertStringContainsString('avatar-'.$choice, $page->filterXPath('//*[@id="nav-user"]//img')->attr('src'));
        } finally {
            unlink($path);
        }
    }

    #[TestWith(['dark'])]
    #[TestWith(['classic'])]
    #[TestWith(['light'])]
    #[TestWith(['paper'])]
    public function testUserCanChangeThemePreferenceFromProfile(string $theme): void
    {
        $user = $this->createUser('theme-scenario@test.local');
        $user->setThemePreference($theme === 'paper' ? 'light' : 'paper');
        $this->createCarMembership($user);

        $this->loginThroughForm('theme-scenario@test.local', 'ScenarioPass123!');
        $this->followRedirectChain();

        $crawler = $this->client->request('GET', '/admin/user/edit');
        $form = $crawler->filterXPath('//form')->form([
            'user_form[themePreference]' => $theme,
        ]);

        $this->client->submit($form);
        $this->followRedirectChain();

        self::assertSame($theme, $this->reloadUser('theme-scenario@test.local')->getThemePreference());
        self::assertSame($theme, $this->client->getCrawler()->filterXPath('//html')->attr('data-theme'));
    }

    public function testUserCanExplicitlyHideWelcomeTour(): void
    {
        $user = $this->createUser('tour-hide-scenario@test.local');
        $this->createCarMembership($user);

        $this->loginThroughForm('tour-hide-scenario@test.local', 'ScenarioPass123!');
        $this->followRedirectChain();

        $crawler = $this->client->request('GET', '/admin/car/show');
        self::assertStringContainsString('id="tour-banner"', (string) $this->client->getResponse()->getContent());

        $config = json_decode($crawler->filterXPath('//*[@id="tour-config"]')->text(), true, 512, JSON_THROW_ON_ERROR);
        $this->client->request('POST', '/admin/user/tour/hide', [
            '_token' => $config['hideToken'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertFalse($this->reloadUser('tour-hide-scenario@test.local')->isShowWelcomeTour());

        $this->client->request('GET', '/admin/car/show');
        self::assertStringNotContainsString('id="tour-banner"', (string) $this->client->getResponse()->getContent());
    }
}
