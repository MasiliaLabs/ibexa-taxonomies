<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Masilia\IbexaTaxonomies\Tree\EntryWriter;

/**
 * A taxonomy tree in memory that is both the reader and the writer: what the real ones do through the content tree. Siblings are
 * in the order of their name in the main language, as a folder sorted by name gives.
 */
final class InMemoryTree implements EntryReader, EntryWriter
{
    /** @var array<int, array{taxonomy: string, identifier: string, names: array<string, string>, main: string, parent: ?int, descriptions: array<string, string>, image: ?int, remote: ?string}> */
    private array $rows = [];

    private int $next = 100;

    /** @var list<string> what was asked of the writer */
    public array $calls = [];

    public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $remoteId): int
    {
        $this->calls[] = 'create '.$identifier;
        $id = $this->next++;
        $this->rows[$id] = ['taxonomy' => $taxonomy, 'identifier' => $identifier, 'names' => $names, 'main' => $mainLanguage, 'parent' => $parentId, 'descriptions' => $descriptions, 'image' => $imageContentId, 'remote' => $remoteId];

        return $id;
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
    }

    public function delete(int $id): void
    {
        $this->calls[] = 'delete '.$id;
        foreach ($this->subtreeIds($this->find($id) ?? throw new \LogicException('no such entry')) as $gone) {
            unset($this->rows[$gone]);
        }
    }

    public function find(int $id): ?TaxonomyEntry
    {
        foreach ($this->all($this->rows[$id]['taxonomy'] ?? '') as $entry) {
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
        foreach ($this->all($taxonomy) as $entry) {
            if ($entry->identifier === $identifier) {
                return $entry;
            }
        }

        return null;
    }

    public function findByRemoteId(string $remoteId): ?TaxonomyEntry
    {
        foreach (array_unique(array_column($this->rows, 'taxonomy')) as $taxonomy) {
            foreach ($this->all($taxonomy) as $entry) {
                if ($entry->remoteId === $remoteId) {
                    return $entry;
                }
            }
        }

        return null;
    }

    public function all(string $taxonomy): array
    {
        $out = [];
        $this->walk($taxonomy, null, [], $out);

        return $out;
    }

    public function count(string $taxonomy): int
    {
        return \count($this->all($taxonomy));
    }

    public function roots(string $taxonomy): array
    {
        return array_values(array_filter($this->all($taxonomy), static fn (TaxonomyEntry $e): bool => $e->parentId === null));
    }

    public function children(TaxonomyEntry $entry): array
    {
        return array_values(array_filter($this->all($entry->taxonomy), static fn (TaxonomyEntry $e): bool => $e->parentId === $entry->id));
    }

    public function descendants(TaxonomyEntry $entry): array
    {
        return array_values(array_filter($this->all($entry->taxonomy), static fn (TaxonomyEntry $e): bool => \in_array($entry->id, $e->path, true)));
    }

    public function subtreeIds(TaxonomyEntry $entry): array
    {
        return [$entry->id, ...array_map(static fn (TaxonomyEntry $e): int => $e->id, $this->descendants($entry))];
    }

    public function purge(string $taxonomy): void
    {
    }

    /**
     * @param list<int>           $path
     * @param list<TaxonomyEntry> $out
     */
    private function walk(string $taxonomy, ?int $parent, array $path, array &$out): void
    {
        $siblings = array_filter($this->rows, static fn (array $row): bool => $row['taxonomy'] === $taxonomy && $row['parent'] === $parent);
        uasort($siblings, static fn (array $a, array $b): int => mb_strtolower($a['names'][$a['main']] ?? '') <=> mb_strtolower($b['names'][$b['main']] ?? ''));
        foreach ($siblings as $id => $row) {
            $out[] = new TaxonomyEntry($id, $taxonomy, $row['identifier'], $row['names'], $row['main'], $parent, \count($path) + 1, $path, $row['remote'], $row['descriptions'], $row['image']);
            $this->walk($taxonomy, $id, [...$path, $id], $out);
        }
    }
}
