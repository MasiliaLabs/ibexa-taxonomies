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
                    ->info('The taxonomies: name => label.')
                    ->useAttributeAsKey('name')
                    ->defaultValue(['tags' => 'Tags', 'categories' => 'Categories'])
                    ->scalarPrototype()->end()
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
