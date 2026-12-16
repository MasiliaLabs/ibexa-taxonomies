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

    /**
     * The identifier of the content type of the entries of a taxonomy: the one that carries the field `masilia_taxonomy_entry` for it.
     *
     * @throws Exception\TaxonomyNotInstalled when no content type carries the marker for the taxonomy
     */
    public function getContentType(string $taxonomy): string;

    /** Whether a content type carries the marker for the taxonomy (it is installed): `getContentType` does not throw. */
    public function hasEntryType(string $taxonomy): bool;

    /** The remote id of the location (a folder) that holds the contents of the entries of a taxonomy. */
    public function getParentLocationRemoteId(string $taxonomy): string;

    /** @return list<string> the scopes (site groups) that have their own entries in the taxonomy; empty when the taxonomy is global */
    public function getScopes(string $taxonomy): array;

    /** Whether the taxonomy has entries per scope (site). */
    public function isScoped(string $taxonomy): bool;

    /** The remote id of the folder of a scope, below the folder of the taxonomy (`taxonomy_<taxonomy>_<scope>_folder`). */
    public function getScopeFolderRemoteId(string $taxonomy, string $scope): string;

    /**
     * The fields of the content type that carry what the entry needs. name is required; description and image are used when the
     * content type has a field of that name. (The identifier is the marker field; the parent of an entry is the location of its content.)
     *
     * @return array{name: string, description: string, image: string}
     */
    public function getFieldMapping(string $taxonomy): array;

    /** Whether the taxonomy has an item in the main menu of the admin (`register_main_menu`, true by default). */
    public function isInMainMenu(string $taxonomy): bool;

    /** Whether the view of an entry has the Content tab (`assigned_content_tab`, true by default). */
    public function hasAssignedContentTab(string $taxonomy): bool;

    /** The taxonomy whose entries are contents of this type, or null when it is not a taxonomy content type. */
    public function getTaxonomyOfContentType(string $contentTypeIdentifier): ?string;
}
