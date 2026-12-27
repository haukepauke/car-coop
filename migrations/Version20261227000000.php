<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Set paper as the default theme for new users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE user ALTER COLUMN theme_preference SET DEFAULT 'paper'");
    }

    public function down(Schema $schema): void
    {
        // Fork: Version20261213000000 had set 'auto' before this one; upstream restores its own earlier 'light'.
        $this->addSql("ALTER TABLE user ALTER COLUMN theme_preference SET DEFAULT 'auto'");
    }
}
