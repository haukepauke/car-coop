<?php

namespace App\Tests\Scenario;

use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[WithEnvironmentVariable('SUPERADMIN', 'root@test.local')]
final class SuperAdminConfigurationScenarioTest extends ScenarioTestCase
{
    public function testConfigurationShowsRunningVersionsAndExtensionStatus(): void
    {
        $this->client->loginUser($this->createUser('root@test.local'));
        $page = $this->client->request('GET', '/superadmin');
        self::assertResponseIsSuccessful();

        $section = $page->filterXPath('//section[@aria-labelledby="configuration-title"]');
        self::assertSame(
            [self::getContainer()->getParameter('app.release'), PHP_VERSION],
            $section->filterXPath('.//dd')->each(static fn ($row) => $row->text())
        );

        self::assertCount(0, $section->filterXPath('.//a'));
        $rows = $section->filterXPath('.//li')->each(static fn ($row) => $row->text());
        foreach (['ctype', 'iconv', 'dom', 'gd', 'imagick', 'intl', 'pdo', 'pdo_mysql'] as $name) {
            self::assertContains($name.' '.(extension_loaded($name) ? 'Loaded' : 'Missing'), $rows);
        }
    }

    public function testLatestVersionBadgeWhenInstalledReleaseMatchesGitHub(): void
    {
        $release = self::getContainer()->getParameter('app.release');
        self::getContainer()->get(MockHttpClient::class)->setResponseFactory(
            new MockResponse(json_encode(['tag_name' => $release], JSON_THROW_ON_ERROR))
        );
        $this->client->loginUser($this->createUser('root@test.local'));
        $page = $this->client->request('GET', '/superadmin');
        self::assertResponseIsSuccessful();

        $section = $page->filterXPath('//section[@aria-labelledby="configuration-title"]');
        self::assertSame('Latest Version', $section->filterXPath('.//dd/span[contains(@class, "badge")]')->text());
        self::assertCount(0, $section->filterXPath('.//a'));
    }

    public function testUpdateBadgeLinksToTheNewerRelease(): void
    {
        self::getContainer()->get(MockHttpClient::class)->setResponseFactory(
            new MockResponse('{"tag_name":"v.99.0.0"}')
        );
        $this->client->loginUser($this->createUser('root@test.local'));
        $page = $this->client->request('GET', '/superadmin');
        self::assertResponseIsSuccessful();

        $link = $page->filterXPath('//section[@aria-labelledby="configuration-title"]//a');
        self::assertStringNotContainsString('Latest Version', $page->text());
        self::assertSame('Update available (v.99.0.0)', $link->text());
        self::assertSame('https://github.com/haukepauke/car-coop/releases/tag/v.99.0.0', $link->attr('href'));
    }

    public function testRegularUserCannotViewServerConfiguration(): void
    {
        $this->client->loginUser($this->createUser('member@test.local'));
        $this->client->request('GET', '/superadmin');
        self::assertResponseStatusCodeSame(403);
    }
}
