<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add car_blackout: periods in which members cannot book a car';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE car_blackout (id INT AUTO_INCREMENT NOT NULL, car_id INT NOT NULL, start_date DATETIME NOT NULL, end_date DATETIME NOT NULL, reason VARCHAR(255) DEFAULT NULL, INDEX IDX_CAR_BLACKOUT_CAR (car_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE car_blackout ADD CONSTRAINT FK_CAR_BLACKOUT_CAR FOREIGN KEY (car_id) REFERENCES car (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE car_blackout');
    }
}
