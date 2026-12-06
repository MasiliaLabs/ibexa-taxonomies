<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\DependencyInjection;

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
                ],
                'admin_group' => [
                    'content_view' => ['full' => ['masilia_taxonomy_entry' => [
                        'controller' => 'Masilia\\Bundle\\IbexaTaxonomies\\Controller\\EntryRedirectController::locationViewAction',
                        'template' => '@MasiliaIbexaTaxonomies/themes/standard/taxonomy/entry.html.twig',
                        'match' => ['@Masilia\\IbexaTaxonomies\\View\\IsEntryContentMatcher' => true],
                    ]]],
                    'admin_ui_forms' => [
                        'content_edit' => [
                            'form_templates' => [['template' => '@MasiliaIbexaTaxonomies/ui/field_type/edit/masilia_taxonomy.html.twig', 'priority' => 0]],
                        ],
                    ],
                ],
            ],
        ]);
        // The texts of the taxonomy page (React) come from the translation domain of this bundle, published to the scripts of the admin.
        $container->prependExtensionConfig('bazinga_js_translation', ['active_domains' => ['masilia_ibexa_taxonomies']]);
        // The type of an entry, for GraphQL, when ibexa/graphql is there.
        if (isset($container->getParameter('kernel.bundles')['OverblogGraphQLBundle'])) {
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

        // Siteaccess-aware settings (ibexa.site_access.config.<scope>.masilia_taxonomy.*): the size of a subtree that can be deleted at
        // once (0: no limit) and how many contents the "used by" dialog lists.
        $container->setParameter('ibexa.site_access.config.default.masilia_taxonomy.admin_ui.delete_subtree_size_limit', 100);
        $container->setParameter('ibexa.site_access.config.default.masilia_taxonomy.admin_ui.contents_limit', 100);

        $config = $this->processConfiguration(new Configuration(), $configs);
        $container->setParameter('masilia_ibexa_taxonomies.taxonomies', $config['taxonomies']);
        $container->setParameter('masilia_ibexa_taxonomies.landing', $config['landing']);
        $container->setParameter('masilia_ibexa_taxonomies.siteaccess_taxonomies', $config['siteaccess_taxonomies']);
    }
}
