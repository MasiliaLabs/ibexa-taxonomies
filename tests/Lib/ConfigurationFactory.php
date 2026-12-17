<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\TaxonomyScopes;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Symfony\Component\Config\Definition\Processor;

/** A configuration with one taxonomy, "tags" (or the ones given), the way the bundle configuration processes it. */
final class ConfigurationFactory
{
    public static function tags(): TaxonomyConfiguration
    {
        return self::with(['tags' => 'Tags']);
    }

    /** @param array<string, string|array<string, mixed>> $taxonomies the label of each taxonomy by name (or its whole configuration) */
    public static function with(array $taxonomies): TaxonomyConfiguration
    {
        $processed = self::processed($taxonomies);

        return new TaxonomyConfiguration($processed['taxonomies'], FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
    }

    /**
     * The taxonomies the way the extension gives them to the code: the definitions of the root, and `scopes` from the sites that list them.
     * A test says `scopes` in a definition for short; here it becomes the list of each of those sites.
     *
     * @param array<string, string|array<string, mixed>>|null $taxonomies null: the default of the package
     *
     * @return array{taxonomies: array<string, array<string, mixed>>}
     */
    public static function processed(?array $taxonomies): array
    {
        $system = [];
        foreach ($taxonomies ?? [] as $name => $definition) {
            if (\is_array($definition) && isset($definition['scopes'])) {
                foreach ((array) $definition['scopes'] as $scope) {
                    $system[$scope]['taxonomies'][] = $name;
                }
                unset($taxonomies[$name]['scopes']);
            }
        }
        $config = ($taxonomies === null ? [] : ['taxonomies' => $taxonomies]) + ($system === [] ? [] : ['system' => $system]);

        return ['taxonomies' => TaxonomyScopes::derive((new Processor())->processConfiguration(new Configuration(), [$config]))];
    }
}
