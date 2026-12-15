<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Separate account deactivation from car retirement and clear inactive group privileges';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD deactivated TINYINT(1) NOT NULL DEFAULT 0');
        // Legacy account deletion left only inactive memberships. New accounts can have none.
        $this->addSql('UPDATE user SET deactivated = 1 WHERE id IN (
            SELECT m.user_id FROM user_type_user m JOIN user_type g ON g.id = m.user_type_id
            GROUP BY m.user_id HAVING MAX(g.active) = 0
        )');
        $this->addSql('UPDATE user_type SET admin = 0 WHERE active = 0');
        $this->addSql("INSERT INTO user_type (car_id, name, price_per_unit, active, admin, fixed, occasional_use)
            SELECT c.id, 'Retired', 0, 0, 0, 1, 0 FROM car c
            LEFT JOIN user_type g ON g.car_id = c.id AND g.active = 0
            WHERE g.id IS NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP deactivated');
    }
}
