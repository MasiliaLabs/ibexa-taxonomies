<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotInstalled;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class TaxonomyConfigurationTest extends TestCase
{
    /** @param array<string, mixed> $config */
    private function configuration(array $config, ?FakeEntryTypes $entryTypes = null): TaxonomyConfiguration
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [$config]);

        return new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), $entryTypes ?? FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
    }

    public function testThePlainLabelShapeStillWorksAndTheDefaultsApply(): void
    {
        $configuration = $this->configuration(['taxonomies' => ['tags' => 'Tags', 'topics' => 'Topics']]);

        self::assertSame(['tags', 'topics'], $configuration->getTaxonomies());
        self::assertSame('Topics', $configuration->getLabel('topics'));
        self::assertSame('taxonomy_entry_topics', $configuration->getContentType('topics'));
        self::assertSame('taxonomy_topics_folder', $configuration->getParentLocationRemoteId('topics'));
        self::assertSame(['name' => 'name', 'description' => 'description', 'image' => 'image'], $configuration->getFieldMapping('topics'));
    }

    public function testTheMenuItemAndTheContentTabCanBeSwitchedOffPerTaxonomy(): void
    {
        $configuration = $this->configuration(['taxonomies' => [
            'tags' => 'Tags',
            'categories' => ['label' => 'Categories', 'register_main_menu' => false, 'assigned_content_tab' => false],
        ]]);

        self::assertTrue($configuration->isInMainMenu('tags'));
        self::assertTrue($configuration->hasAssignedContentTab('tags'));
        self::assertFalse($configuration->isInMainMenu('categories'));
        self::assertFalse($configuration->hasAssignedContentTab('categories'));
    }

    public function testAFullShapeOverridesTheDefaults(): void
    {
        $configuration = $this->configuration(['taxonomies' => [
            'tags' => 'Tags',
            'themes' => ['label' => 'Themes', 'parent_location_remote_id' => 'themes_root', 'field_mappings' => ['name' => 'title']],
        ]], new FakeEntryTypes(['tags' => ['taxonomy_entry_tags'], 'themes' => ['theme']]));

        self::assertSame('theme', $configuration->getContentType('themes'));
        self::assertSame('themes_root', $configuration->getParentLocationRemoteId('themes'));
        self::assertSame(['name' => 'title', 'description' => 'description', 'image' => 'image'], $configuration->getFieldMapping('themes'));
        self::assertSame('themes', $configuration->getTaxonomyOfContentType('theme'));
        self::assertSame('tags', $configuration->getTaxonomyOfContentType('taxonomy_entry_tags'));
        self::assertNull($configuration->getTaxonomyOfContentType('article'));
    }

    public function testTheDefaultTaxonomiesAreTagsAndCategories(): void
    {
        $configuration = $this->configuration([]);

        self::assertSame(['tags', 'categories'], $configuration->getTaxonomies());
        self::assertSame('Categories', $configuration->getLabel('categories'));
    }

    public function testTheContentTypeOfATaxonomyIsTheOneThatCarriesTheMarker(): void
    {
        $configuration = $this->configuration(['taxonomies' => ['tags' => 'Tags', 'categories' => 'Categories']], new FakeEntryTypes(['tags' => ['article_tag']]));

        self::assertSame('article_tag', $configuration->getContentType('tags'));
        self::assertTrue($configuration->hasEntryType('tags'));
        self::assertSame('tags', $configuration->getTaxonomyOfContentType('article_tag'));
        self::assertNull($configuration->getTaxonomyOfContentType('taxonomy_entry_tags'), 'the convention is not a fallback');
    }

    public function testATaxonomyWithoutAMarkedTypeIsNotInstalled(): void
    {
        $configuration = $this->configuration(['taxonomies' => ['tags' => 'Tags', 'categories' => 'Categories']], new FakeEntryTypes(['tags' => ['taxonomy_entry_tags']]));

        self::assertFalse($configuration->hasEntryType('categories'));
        $this->expectException(TaxonomyNotInstalled::class);
        $configuration->getContentType('categories');
    }

    public function testAMarkerThatNamesAnUnconfiguredTaxonomyMakesNoEntries(): void
    {
        $configuration = $this->configuration(['taxonomies' => ['tags' => 'Tags']], new FakeEntryTypes(['tags' => ['taxonomy_entry_tags'], 'ghosts' => ['ghost_entry']]));

        self::assertNull($configuration->getTaxonomyOfContentType('ghost_entry'));
        self::assertSame('tags', $configuration->getTaxonomyOfContentType('taxonomy_entry_tags'));
    }

    public function testASiteListMakesATaxonomyScopedAndNamesTheFolderOfEachSite(): void
    {
        $configuration = $this->configuration(['taxonomies' => [
            'tags' => ['label' => 'Tags', 'scopes' => ['site_group', 'mattcch_group']],
            'categories' => 'Categories',
        ]]);

        self::assertTrue($configuration->isScoped('tags'));
        self::assertSame(['site_group', 'mattcch_group'], $configuration->getScopes('tags'));
        self::assertSame('taxonomy_tags_mattcch_group_folder', $configuration->getScopeFolderRemoteId('tags', 'mattcch_group'));
        self::assertFalse($configuration->isScoped('categories'));
        self::assertSame([], $configuration->getScopes('categories'));
    }
}
