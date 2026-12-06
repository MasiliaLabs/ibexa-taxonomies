<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryAssignment;

interface TaxonomyEntryAssignmentServiceInterface
{
    /** @return list<TaxonomyEntryAssignment> */
    public function loadAssignments(int $contentId, int $versionNo): array;

    /** @return list<TaxonomyEntry> the entries given to the version through one field row (a field of one language) */
    public function loadEntriesOf(int $contentId, int $versionNo, int $fieldId): array;

    /** @return list<int> the ids of the contents that use the entry */
    public function loadContentIds(TaxonomyEntry $entry, bool $withDescendants = false): array;

    public function countUsages(TaxonomyEntry $entry): int;

    /**
     * How many contents use each entry (their published version, the entry itself, not what is below it).
     *
     * @param list<int> $entryIds
     *
     * @return array<int, int> by entry id; an entry that nobody uses is left out
     */
    public function usageCounts(array $entryIds): array;

    /**
     * Replaces the entries of a version through one field row (a field of one language).
     *
     * @param list<int> $entryIds
     */
    public function assign(int $contentId, int $versionNo, int $fieldId, array $entryIds): void;

    public function unassign(int $contentId, int $versionNo, int $fieldId): void;

    /**
     * Gives an entry to several contents through a taxonomy field: each content that changes gets a new published version (made by
     * the current user, who needs to edit it). A content is left as it is, with the reason, when the field is not a field of the entry's
     * taxonomy (or of its branch), when it already has the entry, when the field is full, or when the repository refuses the change.
     *
     * @param list<int> $contentIds
     *
     * @return array{done: list<int>, skipped: array<int, string>} the contents changed, and the reason for each one left alone
     */
    public function assignToContents(TaxonomyEntry $entry, string $fieldIdentifier, array $contentIds): array;

    /**
     * Takes an entry off several contents through a taxonomy field (see assignToContents for the rules).
     *
     * @param list<int> $contentIds
     *
     * @return array{done: list<int>, skipped: array<int, string>}
     */
    public function unassignFromContents(TaxonomyEntry $entry, string $fieldIdentifier, array $contentIds): array;
}
