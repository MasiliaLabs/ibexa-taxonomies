<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/** @internal */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('masilia_ibexa_taxonomies');
        $tree->getRootNode()
            ->children()
                ->arrayNode('taxonomies')
                    ->info('The taxonomies: name => label, or name => { label, content_type, parent_location_remote_id, field_mappings }.')
                    ->useAttributeAsKey('name')
                    ->defaultValue(['tags' => ['label' => 'Tags'], 'categories' => ['label' => 'Categories']])
                    ->beforeNormalization()
                        ->always(static function (mixed $value): mixed {
                            if (!\is_array($value)) {
                                return $value;
                            }
                            // A plain string is the label (the shape before the entries were contents).
                            foreach ($value as $name => $settings) {
                                if (\is_string($settings)) {
                                    $value[$name] = ['label' => $settings];
                                }
                            }

                            return $value;
                        })
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->info('The name shown in the admin (default: the taxonomy name)')->end()
                            ->scalarNode('content_type')->info('The content type of an entry (default: taxonomy_entry_<name>: one type per taxonomy)')->end()
                            ->booleanNode('register_main_menu')->defaultTrue()->info('Whether the taxonomy has an item in the main menu of the admin')->end()
                            ->booleanNode('assigned_content_tab')->defaultTrue()->info('Whether the view of an entry has the Content tab (the contents that use it, assign and unassign)')->end()
                            ->scalarNode('parent_location_remote_id')->info('The remote id of the folder that holds the contents of the entries (default: taxonomy_<name>_folder)')->end()
                            ->arrayNode('field_mappings')
                                ->info('The fields of the content type that carry the identifier and the name of an entry (defaults: identifier, name; and, when the content type has them, description and image)')
                                ->children()
                                    ->scalarNode('identifier')->end()
                                    ->scalarNode('name')->end()
                                    ->scalarNode('description')->info('Optional: a text field, per language')->end()
                                    ->scalarNode('image')->info('Optional: an image asset field')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('landing')
                    ->info('A page on the sites for each entry of a taxonomy: taxonomy => its address. Off for a taxonomy that is not listed.')
                    ->useAttributeAsKey('taxonomy')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('path_prefix')->isRequired()->cannotBeEmpty()->info('The page of an entry is /<path_prefix>/<identifier> (in each siteaccess that uses the taxonomy)')->end()
                            ->integerNode('per_page')->defaultValue(12)->min(1)->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('siteaccess_taxonomies')
                    ->info('The taxonomies a siteaccess (or a siteaccess group) uses; a siteaccess without rule uses all of them.')
                    ->useAttributeAsKey('siteaccess')
                    ->arrayPrototype()->scalarPrototype()->end()->end()
                ->end()
            ->end();

        return $tree;
    }
}
