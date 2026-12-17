<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Bundle;

use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\MasiliaIbexaTaxonomiesExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ExtensionTest extends TestCase
{
    /** @param array<string, mixed> $config */
    private function container(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.project_dir', sys_get_temp_dir());
        (new MasiliaIbexaTaxonomiesExtension())->load([$config], $container);

        return $container;
    }

    public function testTheSettingsOfAScopeAreContextualParameters(): void
    {
        $container = $this->container(['system' => [
            'default' => ['landing' => ['topics' => ['path_prefix' => 'topics', 'per_page' => 12]]],
            'site_fr_group' => ['landing' => ['topics' => ['path_prefix' => 'themes']]],
        ]]);

        self::assertSame('topics', $container->getParameter('ibexa.site_access.config.default.masilia_taxonomy.landing.topics.path_prefix'));
        self::assertSame(12, $container->getParameter('ibexa.site_access.config.default.masilia_taxonomy.landing.topics.per_page'));
        self::assertSame('themes', $container->getParameter('ibexa.site_access.config.site_fr_group.masilia_taxonomy.landing.topics.path_prefix'));
        // What a scope does not say is left to the scope below: nothing is set for it.
        self::assertFalse($container->hasParameter('ibexa.site_access.config.site_fr_group.masilia_taxonomy.landing.topics.per_page'));
    }

    public function testTheSettingsThatWereSetByHandKeepTheirDefaultsAndCanBeChanged(): void
    {
        $defaults = $this->container([]);
        self::assertFalse($defaults->getParameter('ibexa.site_access.config.default.masilia_taxonomy.search.index_embeddings'));
        self::assertSame(100, $defaults->getParameter('ibexa.site_access.config.default.masilia_taxonomy.admin_ui.contents_limit'));
        self::assertSame(3, $defaults->getParameter('ibexa.site_access.config.default.masilia_taxonomy.suggestions.limit'));

        $changed = $this->container(['system' => ['default' => ['search' => ['index_embeddings' => true], 'admin_ui' => ['contents_limit' => 20]]]]);
        self::assertTrue($changed->getParameter('ibexa.site_access.config.default.masilia_taxonomy.search.index_embeddings'));
        self::assertSame(20, $changed->getParameter('ibexa.site_access.config.default.masilia_taxonomy.admin_ui.contents_limit'));
    }

    public function testTheRoutesAreMadeForEachDistinctPrefixOfATaxonomy(): void
    {
        $container = $this->container(['system' => [
            'default' => ['landing' => ['topics' => ['path_prefix' => 'topics'], 'formats' => ['path_prefix' => '/formats/']]],
            'site_fr_group' => ['landing' => ['topics' => ['path_prefix' => 'themes']]],
            'africa_group' => ['landing' => ['topics' => ['path_prefix' => 'topics']]],
            'no_page' => ['landing' => ['formats' => ['path_prefix' => '']]],
        ]]);

        self::assertSame(['topics' => ['topics', 'themes'], 'formats' => ['formats']], $container->getParameter('masilia_ibexa_taxonomies.landing_prefixes'));
    }

    public function testWithoutLandingThereIsNoRoute(): void
    {
        self::assertSame([], $this->container([])->getParameter('masilia_ibexa_taxonomies.landing_prefixes'));
    }

    public function testAllTheTaxonomiesAreSharedWhenNoSiteListsThem(): void
    {
        $taxonomies = $this->container([])->getParameter('masilia_ibexa_taxonomies.taxonomies');

        self::assertSame(['tags', 'categories'], array_keys($taxonomies));
        self::assertSame([], $taxonomies['tags']['scopes']);
    }

    public function testTheScopesOfATaxonomyAreTheSitesThatListIt(): void
    {
        $taxonomies = $this->container([
            'taxonomies' => ['topics' => ['label' => 'Topics'], 'formats' => ['label' => 'Formats']],
            'system' => [
                'site_group' => ['taxonomies' => ['topics', 'formats']],
                'mattcch_group' => ['taxonomies' => ['topics']],
                'default' => ['search' => ['index_embeddings' => true]],
            ],
        ])->getParameter('masilia_ibexa_taxonomies.taxonomies');

        self::assertSame(['site_group', 'mattcch_group'], $taxonomies['topics']['scopes']);
        self::assertSame(['site_group'], $taxonomies['formats']['scopes']);
        self::assertSame('Topics', $taxonomies['topics']['label']);
    }

    public function testATaxonomyListedUnderDefaultIsShared(): void
    {
        $taxonomies = $this->container([
            'taxonomies' => ['topics' => ['label' => 'Topics']],
            'system' => ['default' => ['taxonomies' => ['topics']]],
        ])->getParameter('masilia_ibexa_taxonomies.taxonomies');

        self::assertSame([], $taxonomies['topics']['scopes']);
    }

    public function testTheListOfATaxonomyIsNotASettingOfTheSiteaccess(): void
    {
        $container = $this->container([
            'taxonomies' => ['topics' => ['label' => 'Topics']],
            'system' => ['site_group' => ['taxonomies' => ['topics']]],
        ]);

        self::assertFalse($container->hasParameter('ibexa.site_access.config.site_group.masilia_taxonomy.taxonomies'));
    }

    public function testDefaultAndASiteTogetherIsAnError(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"topics" is listed under `default`');
        $this->container([
            'taxonomies' => ['topics' => ['label' => 'Topics']],
            'system' => ['default' => ['taxonomies' => ['topics']], 'site_group' => ['taxonomies' => ['topics']]],
        ]);
    }

    public function testAnUnknownNameIsAnError(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"unknown", which is not defined');
        $this->container(['taxonomies' => ['topics' => ['label' => 'Topics']], 'system' => ['site_group' => ['taxonomies' => ['unknown']]]]);
    }
}
