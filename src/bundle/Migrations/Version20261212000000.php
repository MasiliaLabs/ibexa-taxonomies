<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The entries are content items in the content tree: the table that kept them (masilia_taxonomy_entries) is dropped. Refused while a
 * row has no content, or a content that is gone: that entry would be lost. `down` brings the table back empty (the entries are read
 * from the content tree, not from it).
 *
 * @internal
 */
final class Version20261212000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop masilia_taxonomy_entries: an entry is a content item and its parent is its location.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'This migration is written for MySQL / MariaDB.');
        if (!$this->connection->createSchemaManager()->tablesExist(['masilia_taxonomy_entries'])) {
            return;
        }

        $without = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM masilia_taxonomy_entries WHERE content_id IS NULL');
        $this->abortIf($without > 0, sprintf('%d entries have no content: they would be lost.', $without));
        $gone = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM masilia_taxonomy_entries e LEFT JOIN ibexa_content c ON c.id = e.content_id WHERE c.id IS NULL');
        $this->abortIf($gone > 0, sprintf('%d entries have a content that no longer exists: they would be lost.', $gone));

        $this->addSql('DROP TABLE masilia_taxonomy_entries');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'This migration is written for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_taxonomy_entries (
                id INT AUTO_INCREMENT NOT NULL,
                taxonomy VARCHAR(100) NOT NULL,
                identifier VARCHAR(190) NOT NULL,
                parent_id INT DEFAULT NULL,
                lft INT NOT NULL DEFAULT 0,
                rgt INT NOT NULL DEFAULT 0,
                level INT NOT NULL DEFAULT 1,
                main_language VARCHAR(20) NOT NULL,
                names LONGTEXT NOT NULL,
                icon VARCHAR(80) DEFAULT NULL,
                color VARCHAR(20) DEFAULT NULL,
                remote_id VARCHAR(100) DEFAULT NULL,
                descriptions LONGTEXT DEFAULT NULL,
                image_content_id INT DEFAULT NULL,
                content_id INT DEFAULT NULL,
                UNIQUE INDEX masilia_taxonomy_entries_identifier (taxonomy, identifier),
                UNIQUE INDEX masilia_taxonomy_entries_remote_id (remote_id),
                UNIQUE INDEX uniq_masilia_taxonomy_entry_content (content_id),
                INDEX masilia_taxonomy_entries_parent (parent_id),
                INDEX masilia_taxonomy_entries_tree (taxonomy, lft),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }
}
