<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Configuration;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotInstalled;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Tree\EntryTypeResolver;

/** @internal */
final readonly class TaxonomyConfiguration implements TaxonomyConfigurationInterface
{
    /**
     * @param array<string, array{label?: string, register_main_menu?: bool, assigned_content_tab?: bool, parent_location_remote_id?: string, scopes?: list<string>, field_mappings?: array{name?: string, description?: string, image?: string}}> $taxonomies    the settings of each taxonomy, by name
     * @param array<string, list<string>>                                                                                                                                                                                                          $siteaccessMap the taxonomies of a siteaccess or of a siteaccess group
     */
    public function __construct(
        private array $taxonomies,
        private array $siteaccessMap,
        private SiteAccessServiceInterface $siteAccessService,
        private EntryTypeResolver $entryTypes,
    ) {
    }

    public function getTaxonomies(): array
    {
        return array_keys($this->taxonomies);
    }

    public function getSiteTaxonomies(): array
    {
        $siteAccess = $this->siteAccessService->getCurrent();
        if ($siteAccess === null) {
            return $this->getTaxonomies();
        }

        $names = [];
        $matched = false;
        foreach ([$siteAccess->name, ...array_map(strval(...), $siteAccess->groups)] as $scope) {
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
        return isset($this->taxonomies[$taxonomy]);
    }

    public function getLabel(string $taxonomy): string
    {
        return $this->taxonomies[$taxonomy]['label'] ?? $taxonomy;
    }

    public function getContentType(string $taxonomy): string
    {
        return $this->entryTypes->typeOf($taxonomy) ?? throw TaxonomyNotInstalled::forTaxonomy($taxonomy);
    }

    public function hasEntryType(string $taxonomy): bool
    {
        return $this->entryTypes->typeOf($taxonomy) !== null;
    }

    public function getParentLocationRemoteId(string $taxonomy): string
    {
        return $this->taxonomies[$taxonomy]['parent_location_remote_id'] ?? 'taxonomy_'.$taxonomy.'_folder';
    }

    public function getScopes(string $taxonomy): array
    {
        return array_values(array_unique($this->taxonomies[$taxonomy]['scopes'] ?? []));
    }

    public function isScoped(string $taxonomy): bool
    {
        return $this->getScopes($taxonomy) !== [];
    }

    public function getScopeFolderRemoteId(string $taxonomy, string $scope): string
    {
        return 'taxonomy_'.$taxonomy.'_'.$scope.'_folder';
    }

    public function getFieldMapping(string $taxonomy): array
    {
        $mappings = $this->taxonomies[$taxonomy]['field_mappings'] ?? [];

        return [
            'name' => $mappings['name'] ?? 'name',
            'description' => $mappings['description'] ?? 'description',
            'image' => $mappings['image'] ?? 'image',
        ];
    }

    public function isInMainMenu(string $taxonomy): bool
    {
        return $this->taxonomies[$taxonomy]['register_main_menu'] ?? true;
    }

    public function hasAssignedContentTab(string $taxonomy): bool
    {
        return $this->taxonomies[$taxonomy]['assigned_content_tab'] ?? true;
    }

    public function getTaxonomyOfContentType(string $contentTypeIdentifier): ?string
    {
        $taxonomy = $this->entryTypes->taxonomyOf($contentTypeIdentifier);

        // A marker that names a taxonomy that is not configured does not make entries.
        return $taxonomy !== null && $this->hasTaxonomy($taxonomy) ? $taxonomy : null;
    }
}
