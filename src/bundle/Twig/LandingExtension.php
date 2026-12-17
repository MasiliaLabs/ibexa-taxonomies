<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Twig;

use Masilia\Bundle\IbexaTaxonomies\Routing\LandingRouteLoader;
use Masilia\Bundle\IbexaTaxonomies\Routing\LandingSettings;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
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
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly LandingSettings $landing,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('masilia_taxonomy_path_url', $this->url(...))];
    }

    public function url(TaxonomyEntry $entry): ?string
    {
        $prefix = $this->landing->prefixOf($entry->taxonomy);
        if ($prefix === null) {
            return null;
        }

        return $this->urls->generate(LandingRouteLoader::routeName($entry->taxonomy, $prefix), ['identifier' => $entry->identifier]);
    }
}
