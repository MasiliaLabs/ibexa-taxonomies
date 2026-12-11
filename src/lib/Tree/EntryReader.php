<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/**
 * Reads the entries of the taxonomies from the content tree: an entry is a content item, its parent is the content of the parent
 * location. An entry is known by the id of its content. Hidden entries (and what is below them) are read and carry `hidden`: the lookups
 * by id, identifier or remote id and the subtree ids include them (a content keeps what it was tagged with); the lists (`all`, `roots`,
 * `children`, `descendants`, `count`) leave them out unless asked.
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
    public function all(string $taxonomy, bool $withHidden = false): array;

    public function count(string $taxonomy, bool $withHidden = false): int;

    /** @return list<TaxonomyEntry> */
    public function roots(string $taxonomy, bool $withHidden = false): array;

    /** @return list<TaxonomyEntry> */
    public function children(TaxonomyEntry $entry, bool $withHidden = false): array;

    /** @return list<TaxonomyEntry> everything below the entry, in tree order */
    public function descendants(TaxonomyEntry $entry, bool $withHidden = false): array;

    /** @return list<int> the id of the entry and the ids of everything below it, hidden entries included */
    public function subtreeIds(TaxonomyEntry $entry): array;

    /** Forgets what was read of the taxonomy: the next read goes back to the content tree. */
    public function purge(string $taxonomy): void;
}
