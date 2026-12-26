<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember the time zone of timed CalDAV bookings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE booking ADD caldav_time_zone VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE booking DROP COLUMN caldav_time_zone');
    }
}
