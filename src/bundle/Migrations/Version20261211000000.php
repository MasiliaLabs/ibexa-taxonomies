<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * An entry is its content item: the id of an entry is the id of its content. The assignments stored the id of the row of the entry
 * (masilia_taxonomy_entries); they now store the id of the content. Run `ibexa:reindex` afterwards: the search index holds the ids.
 *
 * @internal
 */
final class Version20261211000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Assignments of taxonomy entries point to the content id of the entry instead of the id of its row.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'This migration is written for MySQL / MariaDB.');
        if (!$this->connection->createSchemaManager()->tablesExist(['masilia_taxonomy_entries'])) {
            return;
        }

        $missing = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM masilia_taxonomy_assignments a INNER JOIN masilia_taxonomy_entries e ON e.id = a.entry_id WHERE e.content_id IS NULL');
        $this->abortIf($missing > 0, sprintf('%d assignments point to an entry that has no content: they must have a content first (the entries of a taxonomy are contents).', $missing));

        $this->addSql('UPDATE masilia_taxonomy_assignments a INNER JOIN masilia_taxonomy_entries e ON e.id = a.entry_id SET a.entry_id = e.content_id');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'This migration is written for MySQL / MariaDB.');
        if (!$this->connection->createSchemaManager()->tablesExist(['masilia_taxonomy_entries'])) {
            return;
        }

        $this->addSql('UPDATE masilia_taxonomy_assignments a INNER JOIN masilia_taxonomy_entries e ON e.content_id = a.entry_id SET a.entry_id = e.id');
    }
}
