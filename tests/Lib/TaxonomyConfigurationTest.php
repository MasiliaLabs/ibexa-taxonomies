<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class TaxonomyConfigurationTest extends TestCase
{
    /** @param array<string, mixed> $config */
    private function configuration(array $config): TaxonomyConfiguration
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [$config]);

        return new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class));
    }

    public function testThePlainLabelShapeStillWorksAndTheDefaultsApply(): void
    {
        $configuration = $this->configuration(['taxonomies' => ['tags' => 'Tags', 'topics' => 'Topics']]);

        self::assertSame(['tags', 'topics'], $configuration->getTaxonomies());
        self::assertSame('Topics', $configuration->getLabel('topics'));
        self::assertSame('taxonomy_entry_topics', $configuration->getContentType('topics'));
        self::assertSame('taxonomy_topics_folder', $configuration->getParentLocationRemoteId('topics'));
        self::assertSame(['identifier' => 'identifier', 'parent' => 'parent', 'name' => 'name', 'description' => 'description', 'image' => 'image', 'icon' => 'icon', 'color' => 'color'], $configuration->getFieldMapping('topics'));
    }

    public function testAFullShapeOverridesTheDefaults(): void
    {
        $configuration = $this->configuration(['taxonomies' => [
            'tags' => 'Tags',
            'themes' => ['label' => 'Themes', 'content_type' => 'theme', 'parent_location_remote_id' => 'themes_root', 'field_mappings' => ['name' => 'title']],
        ]]);

        self::assertSame('theme', $configuration->getContentType('themes'));
        self::assertSame('themes_root', $configuration->getParentLocationRemoteId('themes'));
        self::assertSame(['identifier' => 'identifier', 'parent' => 'parent', 'name' => 'title', 'description' => 'description', 'image' => 'image', 'icon' => 'icon', 'color' => 'color'], $configuration->getFieldMapping('themes'));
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
}
