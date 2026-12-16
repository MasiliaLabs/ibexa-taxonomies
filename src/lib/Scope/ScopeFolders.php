<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Scope;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * The folders of the scopes of a taxonomy (one per site, below the folder of the taxonomy), and the scope of a location or of a content
 * that is found from its path. A taxonomy without scopes has none: every answer is null.
 *
 * @internal
 */
final class ScopeFolders
{
    /** @var array<string, array<string, int>> the id of the location of each scope folder that exists, by taxonomy and scope */
    private array $ids = [];

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly LocationService $locationService,
        private readonly Repository $repository,
    ) {
    }

    /** @return array<string, int> the location id of the folder of each scope of the taxonomy; a scope whose folder is not made yet is left out */
    public function locationIds(string $taxonomy): array
    {
        $this->ids[$taxonomy] ??= $this->repository->sudo(function () use ($taxonomy): array {
            $ids = [];
            foreach ($this->configuration->getScopes($taxonomy) as $scope) {
                try {
                    $ids[$scope] = $this->locationService->loadLocationByRemoteId($this->configuration->getScopeFolderRemoteId($taxonomy, $scope))->id;
                } catch (NotFoundException) {
                    // Not installed yet: the scope has no folder, so no entry.
                }
            }

            return $ids;
        });

        return $this->ids[$taxonomy];
    }

    /** Whether this location is the folder of a scope of the taxonomy. */
    public function isScopeFolder(string $taxonomy, Location $location): bool
    {
        return \in_array($location->id, $this->locationIds($taxonomy), true);
    }

    /** The scope whose folder is on this path (`/1/4145/4300/4400/`), null when none is (the folder of the taxonomy itself, a global taxonomy). */
    public function scopeOfPath(string $taxonomy, string $pathString): ?string
    {
        $segments = array_map(intval(...), array_filter(explode('/', $pathString), static fn (string $part): bool => $part !== ''));
        foreach ($this->locationIds($taxonomy) as $scope => $id) {
            if (\in_array($id, $segments, true)) {
                return $scope;
            }
        }

        return null;
    }

    public function scopeOfLocationId(string $taxonomy, int $locationId): ?string
    {
        if (!$this->configuration->isScoped($taxonomy)) {
            return null;
        }

        return $this->scopeOfPath($taxonomy, $this->repository->sudo(fn (): string => $this->locationService->loadLocation($locationId)->pathString));
    }

    /** The scope of a content: from its main location, or, for a draft that has none yet, from the locations it is made under. */
    public function scopeOfContent(string $taxonomy, ContentInfo $info, ?VersionInfo $draft = null): ?string
    {
        if (!$this->configuration->isScoped($taxonomy)) {
            return null;
        }

        return $this->repository->sudo(function () use ($taxonomy, $info, $draft): ?string {
            if ($info->mainLocationId !== null) {
                return $this->scopeOfPath($taxonomy, $this->locationService->loadLocation($info->mainLocationId)->pathString);
            }
            if ($draft !== null) {
                foreach ($this->locationService->loadParentLocationsForDraftContent($draft) as $parent) {
                    return $this->scopeOfPath($taxonomy, $parent->pathString);
                }
            }

            return null;
        });
    }
}
