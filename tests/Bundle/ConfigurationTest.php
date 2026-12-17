<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Bundle;

use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\BaseNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ConfigurationTest extends TestCase
{
    /** @param array<string, mixed> $config */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }

    public function testTheSettingsOfASiteAreUnderSystemWithoutDefaults(): void
    {
        $processed = $this->process(['system' => [
            'default' => ['landing' => ['topics' => ['path_prefix' => 'topics', 'per_page' => 12]], 'taxonomies' => ['topics']],
            'site_fr_group' => ['landing' => ['topics' => ['path_prefix' => 'themes']]],
        ]]);

        self::assertSame('topics', $processed['system']['default']['landing']['topics']['path_prefix']);
        self::assertSame(['topics'], $processed['system']['default']['taxonomies']);
        self::assertSame('themes', $processed['system']['site_fr_group']['landing']['topics']['path_prefix']);
        // A scope that does not say a setting leaves it to the scope below: nothing is filled in for it.
        self::assertArrayNotHasKey('per_page', $processed['system']['site_fr_group']['landing']['topics']);
        // (a list that is not said is null, not an empty list that would hide the one of `default`)
        self::assertNull($processed['system']['site_fr_group']['taxonomies']);
    }

    public function testAnEmptyPrefixSaysThereIsNoPageOnThatSite(): void
    {
        $processed = $this->process(['system' => ['site_fr_group' => ['landing' => ['topics' => ['path_prefix' => '']]]]]);

        self::assertSame('', $processed['system']['site_fr_group']['landing']['topics']['path_prefix']);
    }

    public function testTheSettingsThatWereSetByHandAreDeclared(): void
    {
        $processed = $this->process(['system' => ['default' => [
            'search' => ['index_embeddings' => true],
            'admin_ui' => ['contents_limit' => 50, 'delete_subtree_size_limit' => 20],
            'suggestions' => ['limit' => 5, 'field_types' => ['ibexa_string']],
        ]]]);

        self::assertTrue($processed['system']['default']['search']['index_embeddings']);
        self::assertSame(50, $processed['system']['default']['admin_ui']['contents_limit']);
        self::assertSame(['ibexa_string'], $processed['system']['default']['suggestions']['field_types']);
    }

    public function testAnEnvPlaceholderIsAcceptedForIndexEmbeddings(): void
    {
        // What the host writes: '%env(bool:AI_EMBEDDING_INDEX)%'. The container turns it into a placeholder and tells the config tree its prefix
        // (MergeExtensionConfigurationPass), which is what is done here.
        $bag = (new ContainerBuilder())->getParameterBag();
        BaseNode::setPlaceholderUniquePrefix($bag->getEnvPlaceholderUniquePrefix());

        try {
            $placeholder = (string) $bag->get('env(bool:AI_EMBEDDING_INDEX)');
            $processed = $this->process(['system' => ['default' => ['search' => ['index_embeddings' => $placeholder]]]]);
        } finally {
            BaseNode::resetPlaceholders();
        }

        self::assertSame($placeholder, $processed['system']['default']['search']['index_embeddings']);
    }

    public function testTheDefinitionsStayAtTheRootWithoutScopes(): void
    {
        $processed = $this->process(['taxonomies' => ['topics' => ['label' => 'Topics']]]);

        self::assertSame('Topics', $processed['taxonomies']['topics']['label']);
        self::assertArrayNotHasKey('scopes', $processed['taxonomies']['topics']);
    }

    public function testAScopesKeyIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['taxonomies' => ['topics' => ['label' => 'Topics', 'scopes' => ['site_group']]]]);
    }

    public function testASiteListsTheTaxonomiesItHas(): void
    {
        $processed = $this->process(['system' => ['mattcch_group' => ['taxonomies' => ['topics', 'formats']]]]);

        self::assertSame(['topics', 'formats'], $processed['system']['mattcch_group']['taxonomies']);
    }

    public function testTheGlobalLandingAndSiteaccessTaxonomiesKeysAreGone(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['landing' => ['topics' => ['path_prefix' => 'topics']]]);
    }

    public function testSiteaccessTaxonomiesIsGone(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['siteaccess_taxonomies' => ['site_group' => ['topics']]]);
    }
}
