<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Configuration;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/** @internal */
final class TaxonomyConfiguration implements TaxonomyConfigurationInterface
{
    /**
     * @param array<string, string>       $labels             the label of each taxonomy
     * @param array<string, list<string>> $siteaccessMap      the taxonomies of a siteaccess or of a siteaccess group
     */
    public function __construct(
        private readonly array $labels,
        private readonly array $siteaccessMap,
        private readonly SiteAccessServiceInterface $siteAccessService,
    ) {
    }

    public function getTaxonomies(): array
    {
        return array_keys($this->labels);
    }

    public function getSiteTaxonomies(): array
    {
        $siteAccess = $this->siteAccessService->getCurrent();
        if ($siteAccess === null) {
            return $this->getTaxonomies();
        }

        $names = [];
        $matched = false;
        foreach ([$siteAccess->name, ...array_map('strval', $siteAccess->groups)] as $scope) {
            if (isset($this->siteaccessMap[$scope])) {
                $matched = true;
                $names = [...$names, ...$this->siteaccessMap[$scope]];
            }
        }

        // No rule for this siteaccess: it uses all the taxonomies.
        return $matched ? array_values(array_intersect($this->getTaxonomies(), $names)) : $this->getTaxonomies();
    }

    public function hasTaxonomy(string $taxonomy): bool
    {
        return isset($this->labels[$taxonomy]);
    }

    public function getLabel(string $taxonomy): string
    {
        return $this->labels[$taxonomy] ?? $taxonomy;
    }
}
