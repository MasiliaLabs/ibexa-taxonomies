<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\DependencyInjection;

use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * The scopes of a taxonomy come from where it is listed, not from a key of its own: a taxonomy listed under one or more sites
 * (`system.<site>.taxonomies`) has its own branch of entries in each of them; listed under `default`, or nowhere, it is shared by all.
 * The admin and the CLI have no site and need every site's list, so this is read once, when the container is built.
 *
 * @internal
 */
final class TaxonomyScopes
{
    private const string SHARED = 'default';

    /**
     * @param array<string, mixed> $config the processed configuration of the bundle
     *
     * @return array<string, array<string, mixed>> the definitions of the root `taxonomies`, each with its `scopes`
     */
    public static function derive(array $config): array
    {
        /** @var array<string, array<string, mixed>> $definitions */
        $definitions = $config['taxonomies'];
        $sites = [];
        $shared = [];
        foreach ((array) ($config['system'] ?? []) as $scope => $settings) {
            $listed = \is_array($settings) ? ($settings['taxonomies'] ?? []) : [];
            foreach ((array) $listed as $name) {
                if (!isset($definitions[$name])) {
                    throw new InvalidConfigurationException(sprintf('The scope "%s" lists the taxonomy "%s", which is not defined under `taxonomies` (defined: %s).', $scope, $name, implode(', ', array_keys($definitions))));
                }
                if ($scope === self::SHARED) {
                    $shared[$name] = true;
                } else {
                    $sites[$name][$scope] = $scope;
                }
            }
        }

        foreach ($definitions as $name => $definition) {
            if (isset($shared[$name], $sites[$name])) {
                throw new InvalidConfigurationException(sprintf('The taxonomy "%s" is listed under `default` (shared by all the sites) and under %s (a branch of its own): choose one.', $name, implode(', ', array_values($sites[$name]))));
            }
            $definitions[$name]['scopes'] = array_values($sites[$name] ?? []);
        }

        return $definitions;
    }
}
