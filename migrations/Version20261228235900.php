<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Brings the database in line with the mapping, so doctrine:schema:validate passes (checked on MariaDB 11.4).
 *
 * - Drops the "(DC2Type:...)" column comments that DBAL 4 no longer writes or reads.
 * - Gives hand-named indexes the names Doctrine generates. It uses DROP INDEX and ADD INDEX in one statement,
 *   so it also runs on MariaDB 10.4, which has no RENAME INDEX.
 * - The column defaults and the parking_location ON DELETE CASCADE stay as they are; the mapping now declares them.
 */
final class Version20261228235900 extends AbstractMigration
{
    private const DT = "COMMENT '(DC2Type:datetime_immutable)'";

    /** table => [old index, new index, columns, unique] */
    private const INDEXES = [
        ['refresh_token', 'IDX_65A8E4E2A76ED395', 'IDX_C74F2195A76ED395', 'user_id', false],
        ['parking_location', 'IDX_parking_car', 'IDX_381658F9C3C6F69F', 'car_id', false],
        ['parking_location', 'IDX_parking_user', 'IDX_381658F9A76ED395', 'user_id', false],
        ['trip_user', 'IDX_41B18EC7A5BC2E0E', 'IDX_A6AB4522A5BC2E0E', 'trip_id', false],
        ['trip_user', 'IDX_41B18EC7A76ED395', 'IDX_A6AB4522A76ED395', 'user_id', false],
        ['message', 'IDX_message_car', 'IDX_B6BD307FC3C6F69F', 'car_id', false],
        ['message', 'IDX_message_author', 'IDX_B6BD307FF675F31B', 'author_id', false],
        ['car_handbook', 'UNIQ_A24D44F7C3C6F69F', 'UNIQ_7036D5B8C3C6F69F', 'car_id', true],
    ];

    public function getDescription(): string
    {
        return 'Align the schema with the mapping: drop DC2Type comments, use generated index names';
    }

    public function up(Schema $schema): void
    {
        $this->columns('');
        $this->addSql('ALTER TABLE user CHANGE roles roles JSON NOT NULL');
        foreach (self::INDEXES as [$table, $old, $new, $cols, $unique]) {
            $this->renameIndex($table, $old, $new, $cols, $unique);
        }
    }

    public function down(Schema $schema): void
    {
        $this->columns(' '.self::DT);
        $this->addSql("ALTER TABLE user CHANGE roles roles JSON NOT NULL COMMENT '(DC2Type:json)'");
        foreach (self::INDEXES as [$table, $old, $new, $cols, $unique]) {
            $this->renameIndex($table, $new, $old, $cols, $unique);
        }
    }

    private function columns(string $c): void
    {
        $this->addSql("ALTER TABLE refresh_token CHANGE created_at created_at DATETIME NOT NULL$c, CHANGE expires_at expires_at DATETIME NOT NULL$c, CHANGE last_used_at last_used_at DATETIME DEFAULT NULL$c, CHANGE revoked_at revoked_at DATETIME DEFAULT NULL$c");
        $this->addSql("ALTER TABLE reset_password_request CHANGE requested_at requested_at DATETIME NOT NULL$c, CHANGE expires_at expires_at DATETIME NOT NULL$c");
        $this->addSql("ALTER TABLE parking_location CHANGE created_at created_at DATETIME NOT NULL$c");
        $this->addSql("ALTER TABLE message CHANGE created_at created_at DATETIME NOT NULL$c");
        $this->addSql("ALTER TABLE car_handbook CHANGE created_at created_at DATETIME NOT NULL$c, CHANGE updated_at updated_at DATETIME NOT NULL$c");
        $this->addSql("ALTER TABLE invitation CHANGE created_at created_at DATETIME NOT NULL$c");
        $this->addSql("ALTER TABLE messenger_messages CHANGE created_at created_at DATETIME NOT NULL$c, CHANGE available_at available_at DATETIME NOT NULL$c, CHANGE delivered_at delivered_at DATETIME DEFAULT NULL$c");
    }

    private function renameIndex(string $table, string $from, string $to, string $cols, bool $unique): void
    {
        $kind = $unique ? 'UNIQUE INDEX' : 'INDEX';
        $this->addSql("ALTER TABLE $table DROP INDEX $from, ADD $kind $to ($cols)");
    }
}
