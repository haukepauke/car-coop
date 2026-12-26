<?php

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class ProductionLocaleConfigTest extends TestCase
{
    public static function services(): iterable
    {
        yield 'web' => ['app'];
        yield 'worker' => ['messenger'];
    }

    #[DataProvider('services')]
    public function testServiceReceivesFormatLocale(string $service): void
    {
        $compose = Yaml::parseFile(dirname(__DIR__, 2) . '/docker-compose.prod.yml');
        $environment = $compose['services'][$service]['environment'];
        self::assertSame('${APP_FORMAT_LOCALE:-}', $environment['APP_FORMAT_LOCALE'] ?? null);
    }
}
