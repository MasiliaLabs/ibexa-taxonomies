<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies;

/** The taxonomies that exist, and the ones the current siteaccess uses. */
interface TaxonomyConfigurationInterface
{
    /** @return list<string> the names of all the taxonomies */
    public function getTaxonomies(): array;

    /** @return list<string> the names of the taxonomies of the current siteaccess */
    public function getSiteTaxonomies(): array;

    public function hasTaxonomy(string $taxonomy): bool;

    /** The label shown in the admin. */
    public function getLabel(string $taxonomy): string;
}
