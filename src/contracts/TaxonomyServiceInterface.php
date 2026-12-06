<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;

interface TaxonomyServiceInterface
{
    /** @throws \Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound */
    public function loadEntry(int $id): TaxonomyEntry;

    /** @throws \Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound */
    public function loadEntryByIdentifier(string $taxonomy, string $identifier): TaxonomyEntry;

    /** @throws \Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound */
    public function loadEntryByRemoteId(string $remoteId): TaxonomyEntry;

    /** @param list<int> $ids
     *
     * @return array<int, TaxonomyEntry> by id; the ids that do not exist are left out
     */
    public function loadEntries(array $ids): array;

    /** @return list<TaxonomyEntry> the entries without parent, in tree order */
    public function loadRoots(string $taxonomy): array;

    /** @return list<TaxonomyEntry> */
    public function loadChildren(TaxonomyEntry $entry): array;

    /** @return list<TaxonomyEntry> all the entries below, in tree order */
    public function loadDescendants(TaxonomyEntry $entry): array;

    /** @return list<TaxonomyEntry> every entry of the taxonomy, in tree order (the parent before its children) */
    public function loadAllEntries(string $taxonomy, int $offset = 0, ?int $limit = null): array;

    public function countAllEntries(string $taxonomy): int;

    /** @return list<TaxonomyEntry> the ancestors then the entry itself, root first */
    public function getPath(TaxonomyEntry $entry): array;

    /**
     * @throws \Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound
     * @throws \Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry
     */
    public function createEntry(TaxonomyEntryCreateStruct $struct): TaxonomyEntry;

    /** @throws \Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry */
    public function updateEntry(TaxonomyEntry $entry, TaxonomyEntryUpdateStruct $struct): TaxonomyEntry;

    /**
     * Moves the entry (and what is below) under another entry of the same taxonomy, or to the top when the parent is null.
     *
     * @throws \Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry
     */
    public function moveEntry(TaxonomyEntry $entry, ?TaxonomyEntry $newParent): TaxonomyEntry;

    /**
     * Deletes the entry, what is below, and their assignments.
     *
     * @return int how many entries were deleted
     */
    public function deleteEntry(TaxonomyEntry $entry): int;
}
