<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware\ConfigurationProcessor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/** @internal */
final class MasiliaIbexaTaxonomiesExtension extends Extension implements PrependExtensionInterface
{
    public function getAlias(): string
    {
        return 'masilia_ibexa_taxonomies';
    }

    public function prepend(ContainerBuilder $container): void
    {
        // The templates of the field types: how the fields are drawn on the site and in the admin, edited, and described in the content type editor.
        $container->prependExtensionConfig('ibexa', [
            'system' => [
                'default' => [
                    'field_templates' => [['template' => '@MasiliaIbexaTaxonomies/ui/field_type/view/content_fields.html.twig', 'priority' => 0]],
                    'fielddefinition_settings_templates' => [['template' => '@MasiliaIbexaTaxonomies/ui/field_type/view/fielddefinition_settings.html.twig', 'priority' => 0]],
                    'fielddefinition_edit_templates' => [['template' => '@MasiliaIbexaTaxonomies/content_type/field_types.html.twig', 'priority' => 0]],
                    // The role pages show the value of a limitation with a block named after it: the one of the "Taxonomy" limitation.
                    'limitation_value_templates' => [['template' => '@MasiliaIbexaTaxonomies/ui/limitation/taxonomy_value.html.twig', 'priority' => 0]],
                ],
                'admin_group' => [
                    // The folder of a taxonomy and its entries have the taxonomy tree on their left, in place of the content tree.
                    'content_view' => ['full' => ['masilia_taxonomy' => [
                        'controller' => \Ibexa\Bundle\AdminUi\Controller\ContentViewController::class.'::locationViewAction',
                        'template' => '@MasiliaIbexaTaxonomies/themes/admin/taxonomy/location_view.html.twig',
                        'match' => ['@Masilia\\IbexaTaxonomies\\View\\IsTaxonomyLocationMatcher' => true],
                    ]]],
                    'admin_ui_forms' => [
                        'content_edit' => [
                            'form_templates' => [['template' => '@MasiliaIbexaTaxonomies/ui/field_type/edit/masilia_taxonomy.html.twig', 'priority' => 0]],
                        ],
                    ],
                ],
            ],
        ]);
        // The texts of the "Add an entry" script (taxonomy-create.js) come from the translation domain of this bundle, published to the scripts of the admin.
        $container->prependExtensionConfig('bazinga_js_translation', ['active_domains' => ['masilia_ibexa_taxonomies']]);
        // The type of an entry, for GraphQL, when ibexa/graphql is there.
        $bundles = $container->getParameter('kernel.bundles');
        if (\is_array($bundles) && isset($bundles['OverblogGraphQLBundle'])) {
            $container->prependExtensionConfig('overblog_graphql', [
                'definitions' => ['mappings' => ['types' => [['type' => 'yaml', 'dir' => __DIR__.'/../Resources/config/graphql', 'suffix' => '.types']]]],
            ]);
        }
        $container->prependExtensionConfig('doctrine_migrations', [
            'migrations_paths' => [
                'Masilia\\Bundle\\IbexaTaxonomies\\Migrations' => __DIR__.'/../Migrations',
            ],
        ]);
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');
        $loader->load('search_legacy.yaml');
        // The capabilities of the assistant only when masilia/ibexa-ai is there to run them.
        if (interface_exists(\Masilia\Contracts\IbexaAi\Os\Capability::class)) {
            $loader->load('capabilities.yaml');
        }
        // The Kaliop migration step only when that bundle is there.
        if (class_exists(\Kaliop\IbexaMigrationBundle\Core\Executor\RepositoryExecutor::class)) {
            $loader->load('kaliop.yaml');
        }
        // GraphQL only when ibexa/graphql is there.
        if (interface_exists(\Ibexa\Contracts\GraphQL\Schema\Domain\Content\Mapper\FieldDefinition\FieldDefinitionMapper::class)) {
            $loader->load('graphql.yaml');
        }
        // The REST API only when ibexa/rest is there.
        if (class_exists(\Ibexa\Rest\Server\Controller::class)) {
            $loader->load('rest.yaml');
        }
        // The Solr visitor only when Solr is installed.
        if (class_exists(\Ibexa\Contracts\Solr\Query\CriterionVisitor::class)) {
            $loader->load('search_solr.yaml');
        }

        // Siteaccess-aware settings (ibexa.site_access.config.<scope>.masilia_taxonomy.*): how many contents the "Used by" tab lists.
        $container->setParameter('ibexa.site_access.config.default.masilia_taxonomy.admin_ui.contents_limit', 100);
        // An entry with this many entries in its subtree (itself included) or more is not deleted from the REST API nor from the tree: too
        // much goes with it at once.
        $container->setParameter('ibexa.site_access.config.default.masilia_taxonomy.admin_ui.delete_subtree_size_limit', 100);
        // Whether the Solr document of an entry carries the vector of its names and descriptions (needs an embedding model: see the README).
        $container->setParameter('ibexa.site_access.config.default.masilia_taxonomy.search.index_embeddings', false);
        // How many entries are suggested for a text, at most (the suggestions need the setting above).
        $container->setParameter('ibexa.site_access.config.default.masilia_taxonomy.suggestions.limit', 3);
        // The field types whose text says what a content is about (the text sent to the embedding model).
        $container->setParameter('ibexa.site_access.config.default.masilia_taxonomy.suggestions.field_types', ['ibexa_string', 'ibexa_text', 'ibexa_richtext']);

        $config = $this->processConfiguration(new Configuration(), $configs);
        // What each taxonomy is (the root), and the sites that have it (the lists of `system`): see TaxonomyScopes.
        $container->setParameter('masilia_ibexa_taxonomies.taxonomies', TaxonomyScopes::derive($config));

        // The settings that change from one siteaccess (or group) to the next: read with the ConfigResolver (`masilia_taxonomy.<name>`, as the
        // ones above), setting by setting, so that a scope that says one leaves the others to its group or to "default". They are set after
        // the defaults above, so that what a project says wins.
        $processor = new ConfigurationProcessor($container, 'ibexa.site_access.config');
        $prefixes = [];
        foreach ((array) ($config['system'] ?? []) as $scope => $settings) {
            // The list of taxonomies of a scope is not a setting to resolve for the current siteaccess: it gave the scopes above.
            $settings = (array) $settings;
            unset($settings['taxonomies']);
            foreach (self::leaves($settings, '') as $name => $value) {
                $processor->getContextualizer()->setContextualParameter('masilia_taxonomy.'.$name, $scope, $value);
            }
            foreach ((array) ($settings['landing'] ?? []) as $taxonomy => $page) {
                $prefix = trim((string) ($page['path_prefix'] ?? ''), '/');
                if ($prefix !== '') {
                    $prefixes[$taxonomy][$prefix] = $prefix;
                }
            }
        }
        // The routes of the pages of the entries: one for each distinct address of a taxonomy, in whatever scope (see LandingRouteLoader).
        $container->setParameter('masilia_ibexa_taxonomies.landing_prefixes', array_map(array_values(...), $prefixes));
    }

    /**
     * The settings of a scope by their dotted names ("landing.topics.path_prefix"); a setting that the scope does not say is left out.
     *
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function leaves(array $node, string $prefix): array
    {
        $leaves = [];
        foreach ($node as $key => $value) {
            $name = $prefix === '' ? $key : $prefix.'.'.$key;
            if ($value === null) {
                continue;
            }
            if (\is_array($value) && !array_is_list($value)) {
                $leaves += self::leaves($value, $name);
            } else {
                $leaves[$name] = $value;
            }
        }

        return $leaves;
    }
}
