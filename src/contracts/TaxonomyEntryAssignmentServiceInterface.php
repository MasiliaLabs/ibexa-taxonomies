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
}
