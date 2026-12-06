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
        // The REST API only when ibexa/rest is there.
        if (class_exists(\Ibexa\Rest\Server\Controller::class)) {
            $loader->load('rest.yaml');
        }
        // The Solr visitor only when Solr is installed.
        if (class_exists(\Ibexa\Contracts\Solr\Query\CriterionVisitor::class)) {
            $loader->load('search_solr.yaml');
        }

        $config = $this->processConfiguration(new Configuration(), $configs);
        $container->setParameter('masilia_ibexa_taxonomies.taxonomies', $config['taxonomies']);
        $container->setParameter('masilia_ibexa_taxonomies.siteaccess_taxonomies', $config['siteaccess_taxonomies']);
    }
}
