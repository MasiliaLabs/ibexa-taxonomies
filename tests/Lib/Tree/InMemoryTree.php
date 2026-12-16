<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use LogicException;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Masilia\IbexaTaxonomies\Tree\EntryWriter;

/**
 * A taxonomy tree in memory that is both the reader and the writer: what the real ones do through the content tree. Siblings are
 * in the order of their priority (a new or moved entry goes last), as a folder sorted by priority gives.
 */
final class InMemoryTree implements EntryReader, EntryWriter
{
    /** @var array<int, array{taxonomy: string, identifier: string, names: array<string, string>, main: string, parent: ?int, descriptions: array<string, string>, image: ?int, remote: ?string, hidden: bool, prio: int, scope: ?string}> */
    private array $rows = [];

    private int $next = 100;

    /** @var list<string> what was asked of the writer */
    public array $calls = [];

    public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $remoteId, ?string $scope = null): int
    {
        $this->calls[] = 'create '.$identifier;
        $id = $this->next++;
        $scope = $parentId === null ? $scope : ($this->rows[$parentId]['scope'] ?? null);
        $this->rows[$id] = ['taxonomy' => $taxonomy, 'identifier' => $identifier, 'names' => $names, 'main' => $mainLanguage, 'parent' => $parentId, 'descriptions' => $descriptions, 'image' => $imageContentId, 'remote' => $remoteId, 'hidden' => false, 'prio' => $this->lastPriority($taxonomy, $parentId) + 10, 'scope' => $scope];

        return $id;
    }

    /** What the editor does with Hide on the location of an entry (what is below it is hidden with it). */
    public function hide(int $id, bool $hidden = true): void
    {
        $this->rows[$id]['hidden'] = $hidden;
    }

    public function update(TaxonomyEntry $entry, ?string $identifier, ?array $names, ?array $descriptions, ?int $imageContentId): void
    {
        $this->calls[] = 'update '.$entry->identifier;
        $row = &$this->rows[$entry->id];
        $row['identifier'] = $identifier ?? $row['identifier'];
        $row['names'] = $names ?? $row['names'];
        $row['descriptions'] = $descriptions ?? $row['descriptions'];
        $row['image'] = $imageContentId === null ? $row['image'] : ($imageContentId > 0 ? $imageContentId : null);
    }

    public function move(TaxonomyEntry $entry, ?int $parentId): void
    {
        $this->calls[] = 'move '.$entry->identifier;
        $this->rows[$entry->id]['parent'] = $parentId;
        $this->rows[$entry->id]['prio'] = $this->lastPriority($entry->taxonomy, $parentId, $entry->id) + 10;
    }

    public function order(string $taxonomy, ?int $parentId, array $orderedIds, bool $dryRun = false, ?string $scope = null): int
    {
        $this->calls[] = 'order '.implode(',', $orderedIds);
        $changed = 0;
        foreach ($orderedIds as $index => $id) {
            if ($this->rows[$id]['prio'] !== ($index + 1) * 10) {
                ++$changed;
                if (!$dryRun) {
                    $this->rows[$id]['prio'] = ($index + 1) * 10;
                }
            }
        }

        return $changed;
    }

    public function placeLast(int $id, bool $force = false): void
    {
        $this->calls[] = 'placeLast '.$id;
        if ($force || $this->rows[$id]['prio'] === 0) {
            $this->rows[$id]['prio'] = $this->lastPriority($this->rows[$id]['taxonomy'], $this->rows[$id]['parent'], $id) + 10;
        }
    }

    public function delete(int $id): void
    {
        $this->calls[] = 'delete '.$id;
        foreach ($this->subtreeIds($this->find($id) ?? throw new LogicException('no such entry')) as $gone) {
            unset($this->rows[$gone]);
        }
    }

    public function find(int $id): ?TaxonomyEntry
    {
        foreach ($this->all($this->rows[$id]['taxonomy'] ?? '', true) as $entry) {
            if ($entry->id === $id) {
                return $entry;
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
        foreach ($this->all($taxonomy, true) as $entry) {
            if ($entry->identifier === $identifier) {
                return $entry;
            }
        }

        return null;
    }

    public function findInScope(string $taxonomy, string $identifier, ?string $scope): ?TaxonomyEntry
    {
        foreach ($this->all($taxonomy, true) as $entry) {
            if ($entry->identifier === $identifier && $entry->scope === $scope) {
                return $entry;
            }
        }

        return null;
    }

    public function findByRemoteId(string $remoteId): ?TaxonomyEntry
    {
        foreach (array_unique(array_column($this->rows, 'taxonomy')) as $taxonomy) {
            foreach ($this->all($taxonomy, true) as $entry) {
                if ($entry->remoteId === $remoteId) {
                    return $entry;
                }
            }
        }

        return null;
    }

    public function all(string $taxonomy, bool $withHidden = false, ?string $scope = null): array
    {
        $out = [];
        $this->walk($taxonomy, null, [], false, $out);
        if ($scope !== null) {
            $out = array_values(array_filter($out, static fn (TaxonomyEntry $e): bool => $e->scope === $scope));
        }

        return $withHidden ? $out : array_values(array_filter($out, static fn (TaxonomyEntry $e): bool => !$e->hidden));
    }

    public function count(string $taxonomy, bool $withHidden = false, ?string $scope = null): int
    {
        return \count($this->all($taxonomy, $withHidden, $scope));
    }

    public function roots(string $taxonomy, bool $withHidden = false, ?string $scope = null): array
    {
        return array_values(array_filter($this->all($taxonomy, $withHidden, $scope), static fn (TaxonomyEntry $e): bool => $e->parentId === null));
    }

    public function children(TaxonomyEntry $entry, bool $withHidden = false): array
    {
        return array_values(array_filter($this->all($entry->taxonomy, $withHidden), static fn (TaxonomyEntry $e): bool => $e->parentId === $entry->id));
    }

    public function descendants(TaxonomyEntry $entry, bool $withHidden = false): array
    {
        return array_values(array_filter($this->all($entry->taxonomy, $withHidden), static fn (TaxonomyEntry $e): bool => \in_array($entry->id, $e->path, true)));
    }

    public function subtreeIds(TaxonomyEntry $entry): array
    {
        return [$entry->id, ...array_map(static fn (TaxonomyEntry $e): int => $e->id, $this->descendants($entry, true))];
    }

    public function purge(string $taxonomy): void
    {
    }

    private function lastPriority(string $taxonomy, ?int $parent, ?int $except = null): int
    {
        $last = 0;
        foreach ($this->rows as $id => $row) {
            if ($id !== $except && $row['taxonomy'] === $taxonomy && $row['parent'] === $parent) {
                $last = max($last, $row['prio']);
            }
        }

        return $last;
    }

    /**
     * @param list<int>           $path
     * @param list<TaxonomyEntry> $out
     */
    private function walk(string $taxonomy, ?int $parent, array $path, bool $hiddenAbove, array &$out): void
    {
        $siblings = array_filter($this->rows, static fn (array $row): bool => $row['taxonomy'] === $taxonomy && $row['parent'] === $parent);
        uksort($siblings, static fn (int $a, int $b): int => [$siblings[$a]['prio'], $a] <=> [$siblings[$b]['prio'], $b]);
        foreach ($siblings as $id => $row) {
            $hidden = $hiddenAbove || $row['hidden'];
            $out[] = new TaxonomyEntry($id, $taxonomy, $row['identifier'], $row['names'], $row['main'], $parent, \count($path) + 1, $path, $row['remote'], $row['descriptions'], $row['image'], $hidden, $row['scope']);
            $this->walk($taxonomy, $id, [...$path, $id], $hidden, $out);
        }
    }
}
