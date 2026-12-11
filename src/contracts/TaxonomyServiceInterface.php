<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;

interface TaxonomyServiceInterface
{
    /** Where moveEntryRelativeToSibling puts the entry: just before the sibling… */
    public const string MOVE_POSITION_PREV = 'prev';

    /** … or just after it. */
    public const string MOVE_POSITION_NEXT = 'next';

    /** @throws \Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound */
    public function loadEntry(int $id): TaxonomyEntry;

    /** The id of an entry is the id of its content: the same as loadEntry. */
    public function loadEntryByContentId(int $contentId): TaxonomyEntry;

    /** @throws \Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound */
    public function loadEntryByIdentifier(string $taxonomy, string $identifier): TaxonomyEntry;

    /** @throws \Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound */
    public function loadEntryByRemoteId(string $remoteId): TaxonomyEntry;

    /** @param list<int> $ids
     *
     * @return array<int, TaxonomyEntry> by id; the ids that do not exist are left out
     */
    public function loadEntries(array $ids): array;

    /**
     * The lists below leave out the hidden entries (and what is below them) unless `$includeHidden` is true; the loads by id, identifier or
     * remote id always find them, so a content keeps showing and validating what it was tagged with.
     *
     * @return list<TaxonomyEntry> the entries without parent, in tree order
     */
    public function loadRoots(string $taxonomy, bool $includeHidden = false): array;

    /** @return list<TaxonomyEntry> the children in their order (manual: by priority), from $offset, at most $limit of them (null: all) */
    public function loadChildren(TaxonomyEntry $entry, bool $includeHidden = false, int $offset = 0, ?int $limit = null): array;

    public function countChildren(TaxonomyEntry $entry, bool $includeHidden = false): int;

    /** @return list<TaxonomyEntry> all the entries below, in tree order */
    public function loadDescendants(TaxonomyEntry $entry, bool $includeHidden = false): array;

    /** @return list<TaxonomyEntry> every entry of the taxonomy, in tree order (the parent before its children) */
    public function loadAllEntries(string $taxonomy, int $offset = 0, ?int $limit = null, bool $includeHidden = false): array;

    public function countAllEntries(string $taxonomy, bool $includeHidden = false): int;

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
     * Puts the entry just before or after a sibling, under the parent of that sibling (the entry changes parent when it was elsewhere).
     * Siblings are in a manual order: this is the way to set it.
     *
     * @param string $position self::MOVE_POSITION_PREV or self::MOVE_POSITION_NEXT
     *
     * @throws \Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry
     */
    public function moveEntryRelativeToSibling(TaxonomyEntry $entry, TaxonomyEntry $sibling, string $position): TaxonomyEntry;

    /**
     * Deletes the entry, what is below, and their assignments.
     *
     * @return int how many entries were deleted
     */
    public function deleteEntry(TaxonomyEntry $entry): int;
}
