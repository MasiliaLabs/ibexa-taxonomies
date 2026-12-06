<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Configuration;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/** @internal */
final class TaxonomyConfiguration implements TaxonomyConfigurationInterface
{
    /**
     * @param array<string, array{label?: string, content_type?: string, parent_location_remote_id?: string, field_mappings?: array{identifier?: string, parent?: string, name?: string, description?: string, image?: string, icon?: string, color?: string}}> $taxonomies the settings of each taxonomy, by name
     * @param array<string, list<string>> $siteaccessMap      the taxonomies of a siteaccess or of a siteaccess group
     */
    public function __construct(
        private readonly array $taxonomies,
        private readonly array $siteaccessMap,
        private readonly SiteAccessServiceInterface $siteAccessService,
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
        return isset($this->taxonomies[$taxonomy]);
    }

    public function getLabel(string $taxonomy): string
    {
        return $this->taxonomies[$taxonomy]['label'] ?? $taxonomy;
    }

    public function getContentType(string $taxonomy): string
    {
        return $this->taxonomies[$taxonomy]['content_type'] ?? 'taxonomy_entry_'.$taxonomy;
    }

    public function getParentLocationRemoteId(string $taxonomy): string
    {
        return $this->taxonomies[$taxonomy]['parent_location_remote_id'] ?? 'taxonomy_'.$taxonomy.'_folder';
    }

    public function getFieldMapping(string $taxonomy): array
    {
        $mappings = $this->taxonomies[$taxonomy]['field_mappings'] ?? [];

        return [
            'identifier' => $mappings['identifier'] ?? 'identifier',
            'parent' => $mappings['parent'] ?? 'parent',
            'name' => $mappings['name'] ?? 'name',
            'description' => $mappings['description'] ?? 'description',
            'image' => $mappings['image'] ?? 'image',
            'icon' => $mappings['icon'] ?? 'icon',
            'color' => $mappings['color'] ?? 'color',
        ];
    }

    public function getTaxonomyOfContentType(string $contentTypeIdentifier): ?string
    {
        foreach ($this->getTaxonomies() as $taxonomy) {
            if ($this->getContentType($taxonomy) === $contentTypeIdentifier) {
                return $taxonomy;
            }
        }

        return null;
    }
}
