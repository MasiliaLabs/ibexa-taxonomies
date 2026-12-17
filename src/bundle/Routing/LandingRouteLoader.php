<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Routing;

use Masilia\Bundle\IbexaTaxonomies\Controller\EntryViewController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The route of the page of an entry, one per taxonomy and per distinct address (`landing.<taxonomy>.path_prefix` of any siteaccess):
 * /<path_prefix>/<identifier>, named masilia.ibexa_taxonomies.landing.<taxonomy>.<address>. Import it with `type: masilia_taxonomy_landing`.
 *
 * @internal
 */
final class LandingRouteLoader extends Loader
{
    public const string TYPE = 'masilia_taxonomy_landing';
    public const string ROUTE_PREFIX = 'masilia.ibexa_taxonomies.landing.';

    /** @param array<string, list<string>> $prefixes the addresses of the pages of each taxonomy: one for each distinct one of all the siteaccesses */
    public function __construct(private readonly array $prefixes)
    {
        parent::__construct();
    }

    /** The name of the route of the pages of a taxonomy at an address. */
    public static function routeName(string $taxonomy, string $prefix): string
    {
        return self::ROUTE_PREFIX.$taxonomy.'.'.trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $prefix), '_');
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        foreach ($this->prefixes as $taxonomy => $prefixes) {
            foreach ($prefixes as $prefix) {
                $routes->add(self::routeName($taxonomy, $prefix), new Route(
                    '/'.trim($prefix, '/').'/{identifier}',
                    ['_controller' => EntryViewController::class, 'taxonomy' => $taxonomy, 'pathPrefix' => trim($prefix, '/')],
                    ['identifier' => '[A-Za-z0-9_\-]+'],
                    [],
                    '',
                    [],
                    ['GET'],
                ));
            }
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
    }
}
