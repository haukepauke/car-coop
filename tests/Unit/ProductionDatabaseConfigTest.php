<?php

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class ProductionDatabaseConfigTest extends TestCase
{
    public function testWebAndWorkerLetDoctrineDetectMariaDb(): void
    {
        $services = Yaml::parseFile(dirname(__DIR__, 2) . '/docker-compose.prod.yml')['services'];

        foreach (['app', 'messenger'] as $service) {
            // A bare version like 10.4 selects MySQL and makes Messenger issue SKIP LOCKED.
            self::assertStringNotContainsString(
                'serverVersion=',
                $services[$service]['environment']['DATABASE_URL'],
                "$service must use the database server's reported version."
            );
        }
    }
}
