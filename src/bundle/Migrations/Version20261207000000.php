<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The assignments of taxonomy entries to the fields of the contents: one row per entry, field and version, the id of an entry being its
 * content id. A table that exists is left as it is. The entries themselves are contents: they have no table.
 *
 * @internal
 */
final class Version20261207000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create masilia_taxonomy_assignments when it does not exist yet.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'This table is created for MySQL / MariaDB.');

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
    }
}
