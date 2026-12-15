<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store pending email changes and bind API credentials to account changes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD pending_email VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE user ADD email_change_nonce VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE user ADD credential_version INT NOT NULL DEFAULT 0');
        $this->addSql('ALTER TABLE refresh_token ADD credential_version INT NOT NULL DEFAULT 0');
        $this->addSql('UPDATE refresh_token SET revoked_at = CURRENT_TIMESTAMP
            WHERE revoked_at IS NULL AND user_id IN (SELECT id FROM user WHERE is_verified = 0 OR deactivated = 1)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP pending_email');
        $this->addSql('ALTER TABLE user DROP email_change_nonce');
        $this->addSql('ALTER TABLE user DROP credential_version');
        $this->addSql('ALTER TABLE refresh_token DROP credential_version');
    }
}
