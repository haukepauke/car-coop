<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep only the latest car change and account activity day without inferring past activity';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE car ADD last_activity_date DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE car ADD last_activity_type VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE user ADD last_active_date DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE car DROP COLUMN last_activity_date');
        $this->addSql('ALTER TABLE car DROP COLUMN last_activity_type');
        $this->addSql('ALTER TABLE user DROP COLUMN last_active_date');
    }
}
