<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The entries of the taxonomies and their assignments to the fields of the contents. Tables that exist are left as they are.
 *
 * @internal
 */
final class Version20261207000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create masilia_taxonomy_entries and masilia_taxonomy_assignments when they do not exist yet.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are created for MySQL / MariaDB.');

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
                UNIQUE INDEX masilia_taxonomy_entries_identifier (taxonomy, identifier),
                UNIQUE INDEX masilia_taxonomy_entries_remote_id (remote_id),
                INDEX masilia_taxonomy_entries_parent (parent_id),
                INDEX masilia_taxonomy_entries_tree (taxonomy, lft),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_taxonomy_assignments (
                id INT AUTO_INCREMENT NOT NULL,
                entry_id INT NOT NULL,
                content_id INT NOT NULL,
                version_no INT NOT NULL,
                field_id INT NOT NULL,
                UNIQUE INDEX masilia_taxonomy_assignments_unique (entry_id, field_id, version_no),
                INDEX masilia_taxonomy_assignments_field (field_id, version_no),
                INDEX masilia_taxonomy_assignments_content (content_id, version_no),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS masilia_taxonomy_assignments');
        $this->addSql('DROP TABLE IF EXISTS masilia_taxonomy_entries');
    }
}
