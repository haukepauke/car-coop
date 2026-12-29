<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Register push installations, per-type preferences and per-device delivery claims';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE push_subscription (
            installation_id VARCHAR(36) NOT NULL PRIMARY KEY, user_id INT NOT NULL,
            endpoint_hash VARCHAR(64) NOT NULL, enabled BOOLEAN NOT NULL,
            platform VARCHAR(16) NOT NULL, endpoint LONGTEXT NOT NULL, public_key LONGTEXT NOT NULL,
            auth_secret LONGTEXT NOT NULL, FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        )');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_562830F3867498CF ON push_subscription (endpoint_hash)');
        $this->addSql('CREATE INDEX IDX_562830F3A76ED395 ON push_subscription (user_id)');
        $this->addSql('CREATE TABLE push_preference (
            user_id INT NOT NULL, type VARCHAR(48) NOT NULL, enabled BOOLEAN NOT NULL,
            include_own BOOLEAN NOT NULL, PRIMARY KEY (user_id, type),
            FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        )');
        $this->addSql('CREATE TABLE push_delivery (
            event_id VARCHAR(32) NOT NULL, user_id INT NOT NULL, installation_id VARCHAR(36) NOT NULL,
            type VARCHAR(48) NOT NULL, status VARCHAR(16) NOT NULL, created_at INT NOT NULL,
            PRIMARY KEY (event_id, user_id, installation_id, type)
        )');
        $this->addSql('CREATE INDEX IDX_53D1014A8B8E8428 ON push_delivery (created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE push_delivery');
        $this->addSql('DROP TABLE push_preference');
        $this->addSql('DROP TABLE push_subscription');
    }
}
