<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

/** @internal */
final class Configuration extends SiteAccessAware\Configuration
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('masilia_ibexa_taxonomies');
        $tree->getRootNode()
            ->children()
                ->arrayNode('taxonomies')
                    ->info('WHAT each taxonomy is, written once and the same everywhere (the admin, the CLI and every site): name => label, or name => { label, parent_location_remote_id, field_mappings, ... }. WHICH sites have it is `system.<siteaccess or group>.taxonomies`.')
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
                            ->booleanNode('register_main_menu')->defaultTrue()->info('Whether the taxonomy has an item in the main menu of the admin')->end()
                            ->booleanNode('assigned_content_tab')->defaultTrue()->info('Whether the view of an entry has the Content tab (the contents that use it, assign and unassign)')->end()
                            ->scalarNode('parent_location_remote_id')->info('The remote id of the folder that holds the contents of the entries (default: taxonomy_<name>_folder)')->end()
                            ->arrayNode('field_mappings')
                                ->info('The fields of the content type that carry the name of an entry (default: name; and, when the content type has them, description and image). The identifier is in the marker field')
                                ->children()
                                    ->scalarNode('name')->end()
                                    ->scalarNode('description')->info('Optional: a text field, per language')->end()
                                    ->scalarNode('image')->info('Optional: an image asset field')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();

        // What changes from one siteaccess (or group) to the next, under `system`. No default in these nodes: a scope that does not say a
        // setting leaves it to its group or to `default`. Each `info()` says which siteaccess reads it: the FRONT ones (the site a visitor is
        // on), the ADMIN ones, or all.
        $this->generateScopeBaseNode($tree->getRootNode())
            ->arrayNode('landing')
                ->defaultNull()
                ->info('FRONT. The page of each entry of a taxonomy on this site: taxonomy => its address. A taxonomy with no `path_prefix` (empty) has no page on this site.')
                ->useAttributeAsKey('taxonomy')
                ->arrayPrototype()
                    ->children()
                        ->scalarNode('path_prefix')->info('The page of an entry is /<path_prefix>/<identifier>; empty: no page on this site')->end()
                        ->integerNode('per_page')->min(1)->info('The contents listed per page (default 12)')->end()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('taxonomies')
                ->defaultNull()
                ->info('ALL siteaccesses (admin, CLI, front). The names of the taxonomies this site has, among those defined at the root `taxonomies`: a taxonomy listed under a site has its own branch of entries for it (a folder per site). Listed under `default`, or under no site, it is shared by all the sites. Never under `default` and under a site together.')
                ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
            ->arrayNode('search')
                ->info('ALL. Read when a content is indexed (whatever siteaccess saves it or runs ibexa:reindex) and by the Suggest button: the index is shared by the sites, so give it under `default`.')
                ->children()
                    ->booleanNode('index_embeddings')->info('The Solr document of an entry carries the vector of its names and descriptions (needs an embedding model and a Solr 9.8 core)')->end()
                ->end()
            ->end()
            ->arrayNode('admin_ui')
                ->info('ADMIN. Limits of the admin siteaccesses.')
                ->children()
                    ->integerNode('contents_limit')->min(1)->info('How many contents the "Used by" tab of an entry lists')->end()
                    ->integerNode('delete_subtree_size_limit')->min(1)->info('An entry with this many entries in its subtree (itself included) or more is not deleted from the REST API nor from the tree')->end()
                ->end()
            ->end()
            ->arrayNode('suggestions')
                ->info('ADMIN. The suggestions of entries in the content form (they need `search.index_embeddings`).')
                ->children()
                    ->integerNode('limit')->min(1)->info('How many entries are suggested for a text, at most')->end()
                    ->arrayNode('field_types')->defaultNull()->info('The field types whose text says what a content is about (the text sent to the embedding model)')->scalarPrototype()->end()->end()
                ->end()
            ->end()
        ->end();

        return $tree;
    }
}
