<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Routing;

use Masilia\Bundle\IbexaTaxonomies\Controller\EntryViewController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The route of the page of an entry, one per taxonomy that has a `landing` configuration: /<path_prefix>/<identifier>, named
 * masilia.ibexa_taxonomies.landing.<taxonomy>. Import it with `type: masilia_taxonomy_landing`.
 *
 * @internal
 */
final class LandingRouteLoader extends Loader
{
    public const string TYPE = 'masilia_taxonomy_landing';
    public const string ROUTE_PREFIX = 'masilia.ibexa_taxonomies.landing.';

    /** @param array<string, array{path_prefix: string, per_page: int}> $landing */
    public function __construct(private readonly array $landing)
    {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        foreach ($this->landing as $taxonomy => $settings) {
            $routes->add(self::ROUTE_PREFIX.$taxonomy, new Route(
                '/'.trim($settings['path_prefix'], '/').'/{identifier}',
                ['_controller' => EntryViewController::class, 'taxonomy' => $taxonomy],
                ['identifier' => '[A-Za-z0-9_\-]+'],
                [],
                '',
                [],
                ['GET'],
            ));
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
    }
}
