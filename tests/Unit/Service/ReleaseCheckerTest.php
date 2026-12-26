<?php

namespace App\Tests\Unit\Service;

use App\Service\ReleaseChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ReleaseCheckerTest extends TestCase
{
    public function testComparesCachedReleaseWithInstalledVersionNumerically(): void
    {
        $client = new MockHttpClient(new MockResponse('{"tag_name":"v.1.10.0"}'));
        $checker = new ReleaseChecker($client, new ArrayAdapter());

        self::assertSame(['tag' => 'v.1.10.0', 'updateAvailable' => true], $checker->check('v.1.9.9'));
        self::assertFalse($checker->check('v1.10.0')['updateAvailable']);
        self::assertFalse($checker->check('2.0.0')['updateAvailable']);
        self::assertNull($checker->check('dev-main'));
        self::assertSame(1, $client->getRequestsCount());
    }

    public static function unavailableReleases(): iterable
    {
        yield 'rate limited' => ['{}', 403];
        yield 'invalid response' => ['not JSON', 200];
        yield 'unexpected tag' => ['{"tag_name":"latest"}', 200];
        yield 'release candidate' => ['{"tag_name":"v.2.0.0-rc1"}', 200];
        yield 'prerelease' => ['{"tag_name":"v.2.0.0","prerelease":true}', 200];
        yield 'draft' => ['{"tag_name":"v.2.0.0","draft":true}', 200];
    }

    #[DataProvider('unavailableReleases')]
    public function testUnavailableReleaseIsCachedWithoutShowingAnUpdate(string $body, int $status): void
    {
        $client = new MockHttpClient(new MockResponse($body, ['http_code' => $status]));
        $checker = new ReleaseChecker($client, new ArrayAdapter());

        self::assertNull($checker->check('v.1.3.0'));
        self::assertNull($checker->check('v.1.3.0'));
        self::assertSame(1, $client->getRequestsCount());
    }
}
