<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Masilia\IbexaTaxonomies\View\TaxonomyOfLocation;
use PHPUnit\Framework\TestCase;

final class TaxonomyOfLocationTest extends TestCase
{
    private function taxonomies(): TaxonomyOfLocation
    {
        return new TaxonomyOfLocation(ConfigurationFactory::with([
            'tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']],
            'categories' => 'Categories',
        ]));
    }

    public function testTheFolderOfATaxonomyBelongsToIt(): void
    {
        self::assertSame('tags', $this->taxonomies()->of('folder', 'taxonomy_tags_folder'));
        self::assertSame('categories', $this->taxonomies()->of('folder', 'taxonomy_categories_folder'));
    }

    public function testTheFolderOfASiteBelongsToTheTaxonomy(): void
    {
        self::assertSame('tags', $this->taxonomies()->of('folder', 'taxonomy_tags_site_a_group_folder'));
        self::assertSame('tags', $this->taxonomies()->of('folder', 'taxonomy_tags_site_b_group_folder'));
    }

    public function testAnEntryBelongsToItsTaxonomyWhateverItsLocation(): void
    {
        self::assertSame('tags', $this->taxonomies()->of('taxonomy_entry_tags', 'anything'));
        self::assertTrue($this->taxonomies()->isEntryType('taxonomy_entry_tags'));
    }

    public function testAFolderOfASiteIsNotAnEntryType(): void
    {
        self::assertFalse($this->taxonomies()->isEntryType('folder'));
    }

    public function testOtherFoldersAndAMissingRemoteIdBelongToNone(): void
    {
        self::assertNull($this->taxonomies()->of('folder', 'taxonomy_tags_other_group_folder'));
        self::assertNull($this->taxonomies()->of('folder', 'some_other_folder'));
        self::assertNull($this->taxonomies()->of('folder', null));
    }
}
