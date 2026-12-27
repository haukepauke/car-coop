<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store a built-in avatar separately from uploaded car pictures';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE car ADD avatar VARCHAR(20) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE car DROP avatar');
    }
}
