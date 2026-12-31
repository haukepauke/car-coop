<?php

namespace App\Tests\Unit\Service;

use App\Service\PublicUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * A link that leaves the app (copied by hand, or sent by mail) takes its scheme and host from APP_HOMEPAGE_URL,
 * the app's public address.
 */
class PublicUrlTest extends TestCase
{
    #[DataProvider('homepages')]
    public function testThePathGoesUnderTheConfiguredHomepage(string $homepage, string $expected): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects($this->once())
            ->method('generate')
            ->with('app_register_invited', ['hash' => 'h1'], UrlGeneratorInterface::ABSOLUTE_PATH)
            ->willReturn('/register/invited/h1');

        self::assertSame($expected, (new PublicUrl($router, $homepage))->generate('app_register_invited', ['hash' => 'h1']));
    }

    public static function homepages(): iterable
    {
        yield 'plain' => ['https://cars.example.org', 'https://cars.example.org/register/invited/h1'];
        yield 'trailing slash' => ['https://cars.example.org/', 'https://cars.example.org/register/invited/h1'];
        yield 'a port' => ['http://localhost:8080', 'http://localhost:8080/register/invited/h1'];
        // the router's path already carries the app's base path, so the homepage's own path is not added twice
        yield 'a path on the homepage' => ['https://example.org/carcoop/', 'https://example.org/register/invited/h1'];
    }

    #[DataProvider('unusable')]
    public function testAnUnusableHomepageFallsBackToTheRoutersAbsoluteUrl(string $homepage): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects($this->once())
            ->method('generate')
            ->with('app_register_invited', ['hash' => 'h1'], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('http://localhost/register/invited/h1');

        self::assertSame('http://localhost/register/invited/h1', (new PublicUrl($router, $homepage))->generate('app_register_invited', ['hash' => 'h1']));
    }

    public static function unusable(): iterable
    {
        yield 'empty' => [''];
        yield 'no scheme' => ['cars.example.org'];
        yield 'not http' => ['ftp://cars.example.org'];
    }
}
