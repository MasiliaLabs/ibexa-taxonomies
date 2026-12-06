<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A description per language and an image (the id of an image content of the repository) for each entry. Columns that exist are left as they are.
 *
 * @internal
 */
final class Version20261208000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add descriptions and image_content_id to masilia_taxonomy_entries.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are created for MySQL / MariaDB.');

        $this->addSql('ALTER TABLE masilia_taxonomy_entries ADD COLUMN IF NOT EXISTS descriptions LONGTEXT DEFAULT NULL, ADD COLUMN IF NOT EXISTS image_content_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE masilia_taxonomy_entries DROP COLUMN IF EXISTS image_content_id, DROP COLUMN IF EXISTS descriptions');
    }
}
