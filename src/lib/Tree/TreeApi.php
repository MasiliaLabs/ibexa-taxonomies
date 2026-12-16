<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Normalizer;
use Throwable;

/**
 * What the taxonomy tree of the admin asks for, as plain arrays (the controller turns them into JSON): the nodes of a level, the nodes
 * that open the way to some entries, a search, and the bulk move and delete. Reads leave out the hidden entries unless asked; writes
 * go through the taxonomy service, which checks the permissions and sends the events.
 *
 * A node is { id, identifier, name, names, parentId, level, hidden, childCount, locationId }: the id is the content id, the location
 * id is the one the native forms (create under, edit) are opened with.
 *
 * @internal
 */
final readonly class TreeApi
{
    /** The most results a search gives. */
    public const int SEARCH_LIMIT = 50;

    public function __construct(
        private TaxonomyServiceInterface $taxonomies,
        private TaxonomyConfigurationInterface $configuration,
        private ContentService $contentService,
        private LocationService $locationService,
        private Repository $repository,
    ) {
    }

    /**
     * @return array{folder: array{contentId: int, locationId: int}|null, nodes: list<array<string, mixed>>}
     */
    public function root(string $taxonomy, ?string $language, bool $withHidden, ?string $scope = null): array
    {
        $roots = $this->taxonomies->loadRoots($taxonomy, $withHidden, $scope);

        return ['folder' => $this->folder($taxonomy, $scope), 'nodes' => $this->nodes($roots, $language, $withHidden)];
    }

    /**
     * @return array{nodes: list<array<string, mixed>>, total: int}
     */
    public function children(TaxonomyEntry $entry, ?string $language, bool $withHidden, int $offset, ?int $limit): array
    {
        return [
            'nodes' => $this->nodes($this->taxonomies->loadChildren($entry, $withHidden, max(0, $offset), $limit), $language, $withHidden),
            'total' => $this->taxonomies->countChildren($entry, $withHidden),
        ];
    }

    /**
     * The levels that lead to the entries: for each ancestor (and "root"), its children, so the tree can open down to them.
     *
     * @param list<int> $ids
     *
     * @return array<int|string, list<array<string, mixed>>> the children by parent id ("root" for the top level)
     */
    public function subtree(string $taxonomy, array $ids, ?string $language, bool $withHidden, ?string $scope = null): array
    {
        $levels = ['root' => $this->taxonomies->loadRoots($taxonomy, $withHidden, $scope)];
        foreach ($this->taxonomies->loadEntries($ids) as $entry) {
            if ($entry->taxonomy !== $taxonomy) {
                continue;
            }
            foreach ($entry->path as $ancestorId) {
                if (!isset($levels[(string) $ancestorId]) && $ancestorId !== $entry->id) {
                    $levels[(string) $ancestorId] = $this->taxonomies->loadChildren($this->taxonomies->loadEntry($ancestorId), $withHidden);
                }
            }
            $levels[(string) $entry->id] ??= $this->taxonomies->loadChildren($entry, $withHidden);
        }

        $out = [];
        foreach ($levels as $key => $entries) {
            $out[$key] = $this->nodes($entries, $language, $withHidden);
        }

        return $out;
    }

    /**
     * The entries whose name (in any language) or identifier contains the text, with the names of their ancestors.
     *
     * @return list<array<string, mixed>> the nodes, each with "path": the names of the ancestors, root first
     */
    public function search(string $taxonomy, string $query, ?string $language, bool $withHidden, ?string $scope = null): array
    {
        $needle = $this->fold($query);
        if (mb_strlen($needle) < 2) {
            return [];
        }

        $found = [];
        foreach ($this->taxonomies->loadAllEntries($taxonomy, 0, null, $withHidden, $scope) as $entry) {
            if (str_contains($this->fold($entry->identifier), $needle) || array_filter($entry->names, fn (string $name): bool => str_contains($this->fold($name), $needle)) !== []) {
                $found[] = $entry;
                if (\count($found) >= self::SEARCH_LIMIT) {
                    break;
                }
            }
        }

        return $this->describe($found, $language, $withHidden);
    }

    /**
     * The nodes of entries listed out of the tree (search results, suggestions), each with "path": the names of its ancestors, root first.
     *
     * @param list<TaxonomyEntry> $entries
     *
     * @return list<array<string, mixed>>
     */
    public function describe(array $entries, ?string $language, bool $withHidden): array
    {
        $ancestors = $this->taxonomies->loadEntries(array_values(array_unique(array_merge([], ...array_map(static fn (TaxonomyEntry $entry): array => $entry->path, $entries)))));
        $described = [];
        foreach ($this->nodes($entries, $language, $withHidden) as $index => $node) {
            $entry = $entries[$index];
            $node['path'] = array_values(array_map(
                static fn (int $id): string => isset($ancestors[$id]) ? $ancestors[$id]->getName($language) : (string) $id,
                array_filter($entry->path, static fn (int $id): bool => $id !== $entry->id),
            ));
            $described[] = $node;
        }

        return $described;
    }

    /**
     * Moves entries: under a parent (null: to the top level), or next to a sibling (before or after it). Each entry is tried; the ones the
     * service refuses (another taxonomy, into its own subtree, a name already taken, no permission) are in "skipped" with the reason.
     *
     * @param list<int> $ids
     *
     * @return array{done: list<int>, skipped: array<int, string>}
     */
    public function move(array $ids, ?int $parentId, ?int $siblingId, ?string $position): array
    {
        $done = [];
        $skipped = [];
        foreach (array_values(array_unique($ids)) as $id) {
            try {
                $entry = $this->taxonomies->loadEntry($id);
                if ($siblingId !== null) {
                    $this->taxonomies->moveEntryRelativeToSibling($entry, $this->taxonomies->loadEntry($siblingId), $position ?? TaxonomyServiceInterface::MOVE_POSITION_NEXT);
                } elseif ($entry->parentId !== $parentId) {
                    $this->taxonomies->moveEntry($entry, $parentId === null ? null : $this->taxonomies->loadEntry($parentId));
                }
                $done[] = $id;
            } catch (Throwable $e) {
                $skipped[$id] = $e->getMessage();
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    /**
     * Deletes entries with their subtree; an entry whose subtree has $limit entries or more is left alone (it is too much to delete at
     * once from a tree), and an entry that goes with another of the request (its ancestor) is not deleted twice.
     *
     * @param list<int> $ids
     *
     * @return array{done: list<int>, skipped: array<int, string>}
     */
    public function delete(array $ids, int $limit): array
    {
        $done = [];
        $skipped = [];
        $ids = array_values(array_unique($ids));
        foreach ($ids as $id) {
            try {
                $entry = $this->taxonomies->loadEntry($id);
            } catch (TaxonomyEntryNotFound $e) {
                // Deleted with an ancestor of this request already.
                if (!\in_array($id, $done, true)) {
                    $skipped[$id] = $e->getMessage();
                }
                continue;
            }
            try {
                $below = array_map(static fn (TaxonomyEntry $child): int => $child->id, $this->taxonomies->loadDescendants($entry, true));
                $size = 1 + \count($below);
                if ($limit > 0 && $size >= $limit) {
                    $skipped[$id] = sprintf('The entry has %d entries in its subtree: an entry with %d or more is not deleted at once.', $size, $limit);
                    continue;
                }
                $this->taxonomies->deleteEntry($entry);
                $done = [...$done, $id, ...$below];
            } catch (Throwable $e) {
                $skipped[$id] = $e->getMessage();
            }
        }

        return ['done' => array_values(array_unique($done)), 'skipped' => $skipped];
    }

    /**
     * @param list<TaxonomyEntry> $entries
     *
     * @return list<array<string, mixed>>
     */
    private function nodes(array $entries, ?string $language, bool $withHidden): array
    {
        $locations = $this->locationIds(array_map(static fn (TaxonomyEntry $entry): int => $entry->id, $entries));
        $nodes = [];
        foreach ($entries as $entry) {
            $nodes[] = [
                'id' => $entry->id,
                'identifier' => $entry->identifier,
                'name' => $entry->getName($language),
                'names' => $entry->names,
                'mainLanguage' => $entry->mainLanguageCode,
                'parentId' => $entry->parentId,
                'level' => $entry->level,
                'hidden' => $entry->hidden,
                'childCount' => $this->taxonomies->countChildren($entry, $withHidden),
                'locationId' => $locations[$entry->id] ?? null,
            ];
        }

        return $nodes;
    }

    /**
     * @param list<int> $contentIds
     *
     * @return array<int, int> the main location id by content id
     */
    private function locationIds(array $contentIds): array
    {
        if ($contentIds === []) {
            return [];
        }

        return $this->repository->sudo(function () use ($contentIds): array {
            $ids = [];
            foreach ($this->contentService->loadContentInfoList($contentIds) as $info) {
                if ($info->mainLocationId !== null) {
                    $ids[$info->id] = $info->mainLocationId;
                }
            }

            return $ids;
        });
    }

    /** @return array{contentId: int, locationId: int}|null the folder that holds the entries of the taxonomy, or of its site when one is given (an entry made there is of that site) */
    private function folder(string $taxonomy, ?string $scope = null): ?array
    {
        $remoteId = $scope === null ? $this->configuration->getParentLocationRemoteId($taxonomy) : $this->configuration->getScopeFolderRemoteId($taxonomy, $scope);
        try {
            $location = $this->repository->sudo(fn (): \Ibexa\Contracts\Core\Repository\Values\Content\Location => $this->locationService->loadLocationByRemoteId($remoteId));
        } catch (NotFoundException) {
            return null;
        }

        return ['contentId' => $location->contentId, 'locationId' => $location->id];
    }

    /** Lower case without accents: what a search compares. */
    private function fold(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
            $text = (string) preg_replace('/\p{Mn}/u', '', \is_string($decomposed) ? $decomposed : $text);
        }

        return mb_strtolower($text);
    }
}
