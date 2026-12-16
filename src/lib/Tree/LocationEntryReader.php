<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Reads the entries from the repository (the database, never the search index: the index lags behind a write). The tree of a
 * taxonomy is read once, in all the languages, from the folder of the taxonomy down (hidden entries too: they carry `hidden`), and kept in
 * the cache with the tag of the taxonomy; whoever changes an entry content or its location purges it.
 *
 * @internal
 */
final class LocationEntryReader implements EntryReader
{
    private const int PAGE = 200;

    /** @var array<string, list<TaxonomyEntry>> what was read in this request, by taxonomy */
    private array $trees = [];

    /** @var array<string, array<int, TaxonomyEntry>> */
    private array $byId = [];

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EntryFactory $factory,
        private readonly LocationService $locationService,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly LanguageService $languageService,
        private readonly Repository $repository,
        private readonly ?TagAwareCacheInterface $cache = null,
    ) {
    }

    public static function tagOf(string $taxonomy): string
    {
        return 'masilia-taxonomy-tree-'.$taxonomy;
    }

    public function find(int $id): ?TaxonomyEntry
    {
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            $this->tree($taxonomy);
            if (isset($this->byId[$taxonomy][$id])) {
                return $this->byId[$taxonomy][$id];
            }
        }

        return null;
    }

    public function findMany(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            $entry = $this->find($id);
            if ($entry !== null) {
                $found[$id] = $entry;
            }
        }

        return $found;
    }

    public function findByIdentifier(string $taxonomy, string $identifier): ?TaxonomyEntry
    {
        foreach ($this->tree($taxonomy) as $entry) {
            if ($entry->identifier === $identifier) {
                return $entry;
            }
        }

        return null;
    }

    public function findInScope(string $taxonomy, string $identifier, ?string $scope): ?TaxonomyEntry
    {
        foreach ($this->tree($taxonomy) as $entry) {
            if ($entry->identifier === $identifier && $entry->scope === $scope) {
                return $entry;
            }
        }

        return null;
    }

    public function findByRemoteId(string $remoteId): ?TaxonomyEntry
    {
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            foreach ($this->tree($taxonomy) as $entry) {
                if ($entry->remoteId === $remoteId) {
                    return $entry;
                }
            }
        }

        return null;
    }

    public function all(string $taxonomy, bool $withHidden = false, ?string $scope = null): array
    {
        $tree = $this->tree($taxonomy);
        if ($scope !== null) {
            $tree = array_values(array_filter($tree, static fn (TaxonomyEntry $entry): bool => $entry->scope === $scope));
        }

        return $withHidden ? $tree : array_values(array_filter($tree, static fn (TaxonomyEntry $entry): bool => !$entry->hidden));
    }

    /** @return list<TaxonomyEntry> the whole tree, hidden entries included */
    private function tree(string $taxonomy): array
    {
        if (!isset($this->trees[$taxonomy])) {
            $this->trees[$taxonomy] = $this->cache === null
                ? $this->read($taxonomy)
                : $this->cache->get(self::tagOf($taxonomy).'.v3', function (ItemInterface $item) use ($taxonomy): array {
                    $item->tag([self::tagOf($taxonomy)]);

                    return $this->read($taxonomy);
                });
            $this->byId[$taxonomy] = [];
            foreach ($this->trees[$taxonomy] as $entry) {
                $this->byId[$taxonomy][$entry->id] = $entry;
            }
        }

        return $this->trees[$taxonomy];
    }

    public function count(string $taxonomy, bool $withHidden = false, ?string $scope = null): int
    {
        return \count($this->all($taxonomy, $withHidden, $scope));
    }

    public function roots(string $taxonomy, bool $withHidden = false, ?string $scope = null): array
    {
        return array_values(array_filter($this->all($taxonomy, $withHidden, $scope), static fn (TaxonomyEntry $entry): bool => $entry->parentId === null));
    }

    public function children(TaxonomyEntry $entry, bool $withHidden = false): array
    {
        return array_values(array_filter($this->all($entry->taxonomy, $withHidden), static fn (TaxonomyEntry $other): bool => $other->parentId === $entry->id));
    }

    public function descendants(TaxonomyEntry $entry, bool $withHidden = false): array
    {
        return array_values(array_filter($this->all($entry->taxonomy, $withHidden), static fn (TaxonomyEntry $other): bool => \in_array($entry->id, $other->path, true)));
    }

    public function subtreeIds(TaxonomyEntry $entry): array
    {
        return [$entry->id, ...array_map(static fn (TaxonomyEntry $other): int => $other->id, $this->descendants($entry, true))];
    }

    public function purge(string $taxonomy): void
    {
        unset($this->trees[$taxonomy], $this->byId[$taxonomy]);
        $this->cache?->invalidateTags([self::tagOf($taxonomy)]);
    }

    /** @return list<TaxonomyEntry> */
    private function read(string $taxonomy): array
    {
        return $this->repository->sudo(function () use ($taxonomy): array {
            $folder = $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy));
            $typeId = $this->contentTypeService->loadContentTypeByIdentifier($this->configuration->getContentType($taxonomy))->id;
            $languages = [];
            foreach ($this->languageService->loadLanguages() as $language) {
                $languages[] = $language->languageCode;
            }

            // A scoped taxonomy has a folder per scope below its own: what is below it has that scope; an entry directly below the taxonomy
            // folder is in no scope (what the taxonomy had before it was split).
            $scopeFolders = [];
            foreach ($this->configuration->getScopes($taxonomy) as $scope) {
                $scopeFolders[$this->configuration->getScopeFolderRemoteId($taxonomy, $scope)] = $scope;
            }

            $entries = [];
            $this->collect($taxonomy, $typeId, $languages, $folder, [], $entries, null, $scopeFolders);

            return $entries;
        });
    }

    /**
     * @param list<string>          $languages
     * @param list<int>             $path
     * @param list<TaxonomyEntry>   $entries
     * @param array<string, string> $scopeFolders the scope of each scope folder, by remote id (only looked for below the folder of the taxonomy)
     */
    private function collect(string $taxonomy, int $typeId, array $languages, Location $parent, array $path, array &$entries, ?string $scope = null, array $scopeFolders = []): void
    {
        for ($offset = 0;; $offset += self::PAGE) {
            $page = $this->locationService->loadLocationChildren($parent, $offset, self::PAGE)->locations;

            $infos = [];
            foreach ($page as $location) {
                if ($location->getContentInfo()->contentTypeId === $typeId) {
                    $infos[$location->contentId] = $location->getContentInfo();
                }
            }
            $contents = $infos === [] ? [] : iterator_to_array($this->contentService->loadContentListByContentInfo(array_values($infos), $languages, false));

            foreach ($page as $location) {
                if ($scopeFolders !== [] && isset($scopeFolders[$location->remoteId])) {
                    $this->collect($taxonomy, $typeId, $languages, $location, [], $entries, $scopeFolders[$location->remoteId]);
                    continue;
                }
                $content = $contents[$location->contentId] ?? null;
                if ($content === null) {
                    continue;
                }
                $entry = $this->factory->create($content, $taxonomy, $path, $location->invisible, $scope);
                if ($entry === null) {
                    continue;
                }
                $entries[] = $entry;
                $this->collect($taxonomy, $typeId, $languages, $location, [...$path, $entry->id], $entries, $scope);
            }

            if (\count($page) < self::PAGE) {
                return;
            }
        }
    }
}
