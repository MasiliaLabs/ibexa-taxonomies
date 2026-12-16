<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Scope;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Masilia\Contracts\IbexaSites\SiteReader;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * The site (scope) a content of the site tree belongs to: the site whose root location is above it. It needs masilia/ibexa-sites, which
 * knows the root of each site; without it the answer is always null (the form then falls back to the scope of the siteaccess).
 *
 * @internal
 */
final class ContentScope
{
    /** @var array<int, string>|null the identifier of each site, by the id of its root location */
    private ?array $roots = null;

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly LocationService $locationService,
        private readonly Repository $repository,
        private readonly ?SiteReader $sites = null,
    ) {
    }

    /** The scope of a location (the content made below it), null when it is in no site of the taxonomy. */
    public function scopeOfLocationId(string $taxonomy, int $locationId): ?string
    {
        if (!$this->configuration->isScoped($taxonomy) || $this->sites === null) {
            return null;
        }
        $path = $this->repository->sudo(fn (): string => $this->locationService->loadLocation($locationId)->pathString);

        return $this->scopeOfPath($taxonomy, $path);
    }

    public function scopeOfContent(string $taxonomy, ContentInfo $info): ?string
    {
        return $info->mainLocationId === null ? null : $this->scopeOfLocationId($taxonomy, $info->mainLocationId);
    }

    /** The scope of a version: from the location of its content, or, for a draft with none yet, from the locations it is made under. */
    public function scopeOfVersion(string $taxonomy, VersionInfo $version): ?string
    {
        if (!$this->configuration->isScoped($taxonomy) || $this->sites === null) {
            return null;
        }
        $info = $version->getContentInfo();
        if ($info->mainLocationId !== null) {
            return $this->scopeOfLocationId($taxonomy, $info->mainLocationId);
        }

        return $this->repository->sudo(function () use ($taxonomy, $version): ?string {
            foreach ($this->locationService->loadParentLocationsForDraftContent($version) as $parent) {
                return $this->scopeOfPath($taxonomy, $parent->pathString);
            }

            return null;
        });
    }

    /**
     * The sites of a content that has a location in more than one: every site where it is, the one of its main location first. The content
     * is then for each of them (it may carry the entries of any), where `scopeOfContent` only knows the main one.
     *
     * @return list<string>
     */
    public function scopesOfContent(string $taxonomy, ContentInfo $info): array
    {
        $mainLocationId = $info->mainLocationId;
        if (!$this->configuration->isScoped($taxonomy) || $this->sites === null || $mainLocationId === null) {
            return [];
        }
        $paths = $this->repository->sudo(function () use ($info, $mainLocationId): array {
            $paths = [$this->locationService->loadLocation($mainLocationId)->pathString];
            foreach ($this->locationService->loadLocations($info) as $location) {
                $paths[] = $location->pathString;
            }

            return $paths;
        });

        return $this->scopesOfPaths($taxonomy, $paths);
    }

    /**
     * The sites of a version: from the locations of its content, or, for a draft with none yet, from every location it is made under.
     *
     * @return list<string>
     */
    public function scopesOfVersion(string $taxonomy, VersionInfo $version): array
    {
        if (!$this->configuration->isScoped($taxonomy) || $this->sites === null) {
            return [];
        }
        $info = $version->getContentInfo();
        if ($info->mainLocationId !== null) {
            return $this->scopesOfContent($taxonomy, $info);
        }

        return $this->scopesOfPaths($taxonomy, $this->repository->sudo(fn (): array => array_values(array_map(
            static fn ($parent): string => $parent->pathString,
            [...$this->locationService->loadParentLocationsForDraftContent($version)],
        ))));
    }

    /**
     * The sites of locations that the content is going to be made under (the form of a new content).
     *
     * @param list<int> $locationIds
     *
     * @return list<string>
     */
    public function scopesOfLocationIds(string $taxonomy, array $locationIds): array
    {
        if (!$this->configuration->isScoped($taxonomy) || $this->sites === null) {
            return [];
        }

        return $this->scopesOfPaths($taxonomy, $this->repository->sudo(fn (): array => array_map(
            fn (int $id): string => $this->locationService->loadLocation($id)->pathString,
            $locationIds,
        )));
    }

    /**
     * @param list<string> $paths
     *
     * @return list<string> the sites of the paths, each once, in the order met
     */
    private function scopesOfPaths(string $taxonomy, array $paths): array
    {
        $scopes = [];
        foreach ($paths as $path) {
            $scope = $this->scopeOfPath($taxonomy, $path);
            if ($scope !== null && !\in_array($scope, $scopes, true)) {
                $scopes[] = $scope;
            }
        }

        return $scopes;
    }

    public function scopeOfPath(string $taxonomy, string $pathString): ?string
    {
        if (!$this->configuration->isScoped($taxonomy)) {
            return null;
        }
        $segments = array_map(intval(...), array_filter(explode('/', $pathString), static fn (string $part): bool => $part !== ''));
        foreach ($this->roots() as $rootId => $identifier) {
            if (\in_array($rootId, $segments, true) && \in_array($identifier, $this->configuration->getScopes($taxonomy), true)) {
                return $identifier;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    private function roots(): array
    {
        if ($this->roots === null) {
            $this->roots = [];
            foreach ($this->sites?->list() ?? [] as $site) {
                $this->roots[$site->rootLocationId] = $site->identifier;
            }
        }

        return $this->roots;
    }
}
