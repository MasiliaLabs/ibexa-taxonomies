<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The content item of each entry (the fields of an entry live in a content of the content type of its taxonomy). Null until the
 * entry has one; unique, so a content is the content of one entry only. A column or index that exists is left as it is.
 *
 * @internal
 */
final class Version20261209000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add content_id (unique) to masilia_taxonomy_entries.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are created for MySQL / MariaDB.');

        $this->addSql('ALTER TABLE masilia_taxonomy_entries ADD COLUMN IF NOT EXISTS content_id INT DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_masilia_taxonomy_entry_content ON masilia_taxonomy_entries (content_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS uniq_masilia_taxonomy_entry_content ON masilia_taxonomy_entries');
        $this->addSql('ALTER TABLE masilia_taxonomy_entries DROP COLUMN IF EXISTS content_id');
    }
}
