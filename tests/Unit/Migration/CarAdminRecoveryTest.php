<?php

namespace App\Tests\Unit\Migration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261215020000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CarAdminRecoveryTest extends TestCase
{
    public function testRecoveryIsScopedToEligibleGroupsAndSafeToRepeat(): void
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261215020000.php';
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE user (id INT PRIMARY KEY, is_verified INT, deactivated INT)');
        $db->executeStatement('CREATE TABLE user_type (id INT PRIMARY KEY, car_id INT, active INT, admin INT, occasional_use INT)');
        $db->executeStatement('CREATE TABLE user_type_user (user_type_id INT, user_id INT)');
        $db->executeStatement('CREATE TABLE invitation (user_type_id INT, status VARCHAR(10))');
        $db->executeStatement('INSERT INTO user VALUES (1,1,0), (2,1,0), (3,0,0), (4,1,1)');

        // Car 1 has two regular groups, guests, retired members and an empty admin group.
        // Car 2 has eligible guests only. Car 3 already has an occasional admin.
        // Car 4 has no eligible members. Car 5 has an unverified admin only.
        $db->executeStatement('INSERT INTO user_type VALUES
            (11,1,1,0,0), (12,1,1,0,0), (13,1,1,0,1), (14,1,0,0,0), (15,1,1,1,0),
            (21,2,1,0,1), (22,2,1,0,1), (23,2,1,0,0), (24,2,1,0,0),
            (31,3,1,1,1), (32,3,1,0,0),
            (41,4,0,0,0), (42,4,1,0,0),
            (51,5,1,1,0), (52,5,1,0,0)');
        $db->executeStatement('INSERT INTO user_type_user VALUES
            (11,1), (12,2), (13,1), (14,2),
            (21,1), (22,2), (23,4), (24,3),
            (31,1), (32,2), (41,1), (51,3), (52,2)');
        $db->executeStatement("INSERT INTO invitation SELECT id, 'new' FROM user_type");

        $migration = new Version20261215020000($db, new NullLogger());
        $migration->up(new Schema());
        $apply = static function () use ($db, $migration): void {
            foreach ($migration->getSql() as $query) {
                $db->executeStatement($query->getStatement());
            }
        };
        $apply();
        self::assertSame([11, 12, 15, 21, 22, 31, 51, 52], $db->fetchFirstColumn(
            'SELECT id FROM user_type WHERE admin = 1 ORDER BY id'
        ));
        self::assertSame([11, 12, 15, 21, 22, 51, 52], $db->fetchFirstColumn(
            "SELECT user_type_id FROM invitation WHERE status = 'expired' ORDER BY user_type_id"
        ));

        $db->executeStatement("INSERT INTO invitation VALUES (11, 'new')");
        $apply();
        self::assertSame(1, $db->fetchOne("SELECT COUNT(*) FROM invitation WHERE user_type_id = 11 AND status = 'new'"));
    }
}
