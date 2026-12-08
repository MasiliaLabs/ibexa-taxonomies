<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/**
 * Reads the entries of the taxonomies from the content tree: an entry is a content item, its parent is the content of the parent
 * location. An entry is known by the id of its content. Hidden entries (and what is below them) are not read.
 *
 * @internal
 */
interface EntryReader
{
    /** The entry whose content has this id, or null (the content is not an entry of a taxonomy). */
    public function find(int $id): ?TaxonomyEntry;

    /**
     * @param list<int> $ids
     *
     * @return array<int, TaxonomyEntry> by id; the ids that are not entries are left out
     */
    public function findMany(array $ids): array;

    public function findByIdentifier(string $taxonomy, string $identifier): ?TaxonomyEntry;

    public function findByRemoteId(string $remoteId): ?TaxonomyEntry;

    /** @return list<TaxonomyEntry> all the entries of the taxonomy, in tree order */
    public function all(string $taxonomy): array;

    public function count(string $taxonomy): int;

    /** @return list<TaxonomyEntry> */
    public function roots(string $taxonomy): array;

    /** @return list<TaxonomyEntry> */
    public function children(TaxonomyEntry $entry): array;

    /** @return list<TaxonomyEntry> everything below the entry, in tree order */
    public function descendants(TaxonomyEntry $entry): array;

    /** @return list<int> the id of the entry and the ids of everything below it */
    public function subtreeIds(TaxonomyEntry $entry): array;

    /** Forgets what was read of the taxonomy: the next read goes back to the content tree. */
    public function purge(string $taxonomy): void;
}
