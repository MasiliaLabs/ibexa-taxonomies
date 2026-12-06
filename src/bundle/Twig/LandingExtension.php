<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Twig;

use Masilia\Bundle\IbexaTaxonomies\Routing\LandingRouteLoader;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * masilia_taxonomy_path_url(entry): the address of the page of an entry, or null when its taxonomy has no page (see `landing`).
 *
 * @internal
 */
final class LandingExtension extends AbstractExtension
{
    /** @param array<string, array{path_prefix: string, per_page: int}> $landing */
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(param: 'masilia_ibexa_taxonomies.landing')]
        private readonly array $landing,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('masilia_taxonomy_path_url', $this->url(...))];
    }

    public function url(TaxonomyEntry $entry): ?string
    {
        if (!isset($this->landing[$entry->taxonomy])) {
            return null;
        }

        return $this->urls->generate(LandingRouteLoader::ROUTE_PREFIX.$entry->taxonomy, ['identifier' => $entry->identifier]);
    }
}
