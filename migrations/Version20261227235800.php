<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fork only. Upstream's Version20261227000000 makes 'paper' the default theme for new users; this fork's default is
 * 'auto' (follows the device's light or dark setting), as User::DEFAULT_THEME says, so the column default goes back.
 */
final class Version20261227235800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Fork: keep 'auto' as the default theme for new users";
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE user ALTER theme_preference SET DEFAULT 'auto'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE user ALTER theme_preference SET DEFAULT 'paper'");
    }
}
