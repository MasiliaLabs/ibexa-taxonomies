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

    /** The identifier of the content type of the entries of a taxonomy. */
    public function getContentType(string $taxonomy): string;

    /** The remote id of the location (a folder) that holds the contents of the entries of a taxonomy. */
    public function getParentLocationRemoteId(string $taxonomy): string;

    /**
     * The fields of the content type that carry what the entry needs. identifier, parent and name are required; description, image,
     * icon and color are used when the content type has a field of that name.
     *
     * @return array{identifier: string, parent: string, name: string, description: string, image: string, icon: string, color: string}
     */
    public function getFieldMapping(string $taxonomy): array;

    /** The taxonomy whose entries are contents of this type, or null when it is not a taxonomy content type. */
    public function getTaxonomyOfContentType(string $contentTypeIdentifier): ?string;
}
