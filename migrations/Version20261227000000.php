<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Owner approval of bookings: car.booking_approval switch and booking.decision_note';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE car ADD booking_approval TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE booking ADD decision_note VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // Older code knows only fixed and maybe and reads anything else as confirmed: open requests become
        // tentative, declined requests (never a slot) are removed.
        $this->addSql("UPDATE booking SET status = 'maybe' WHERE status = 'requested'");
        $this->addSql("DELETE FROM booking WHERE status = 'declined'");
        $this->addSql('ALTER TABLE car DROP booking_approval');
        $this->addSql('ALTER TABLE booking DROP decision_note');
    }
}
