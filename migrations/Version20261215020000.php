<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Restore car administrators on unmanaged cars, preferring regular groups';
    }

    public function up(Schema $schema): void
    {
        // Only groups with a member who can sign in participate in either decision.
        // MIN(occasional_use) is 1 only when all eligible members are occasional.
        $promotions = <<<'SQL'
            SELECT id, car_id FROM (
                SELECT DISTINCT g.id, g.car_id, g.occasional_use,
                    MIN(g.occasional_use) OVER (PARTITION BY g.car_id) AS preferred_type,
                    MAX(g.admin) OVER (PARTITION BY g.car_id) AS has_admin
                FROM user_type g
                JOIN user_type_user m ON m.user_type_id = g.id
                JOIN user u ON u.id = m.user_id
                WHERE g.active = 1 AND g.car_id IS NOT NULL
                  AND u.is_verified = 1 AND u.deactivated = 0
            ) eligible
            WHERE has_admin = 0 AND occasional_use = preferred_type
            SQL;

        // A newly promoted inviter could also make a previously invalid invitation
        // to an empty admin group usable. Expire both kinds before granting rights.
        $this->addSql(<<<SQL
            UPDATE invitation SET status = 'expired'
            WHERE status = 'new' AND user_type_id IN (
                SELECT g.id FROM user_type g
                JOIN ($promotions) p ON p.car_id = g.car_id
                WHERE g.id = p.id OR (g.active = 1 AND g.admin = 1)
            )
            SQL);

        $this->addSql(<<<SQL
            UPDATE user_type SET admin = 1
            WHERE id IN (SELECT id FROM ($promotions) promoted)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Cannot distinguish migrated grants from later administrator decisions or safely reopen invitations.');
    }
}
