<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Service;

use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;

/** @internal */
final class TaxonomyEntryAssignmentService implements TaxonomyEntryAssignmentServiceInterface
{
    public function __construct(
        private readonly AssignmentGateway $assignments,
        private readonly EntryGateway $entries,
        private readonly BulkAssigner $bulk,
    ) {
    }

    public function loadAssignments(int $contentId, int $versionNo): array
    {
        return $this->assignments->findByVersion($contentId, $versionNo);
    }

    public function loadEntriesOf(int $contentId, int $versionNo, int $fieldId): array
    {
        $ids = $this->assignments->findEntryIds($fieldId, $versionNo);
        $entries = $this->entries->findByIds($ids);

        return array_values(array_filter(array_map(static fn (int $id): ?TaxonomyEntry => $entries[$id] ?? null, $ids)));
    }

    public function loadContentIds(TaxonomyEntry $entry, bool $withDescendants = false): array
    {
        return $this->assignments->findContentIds($withDescendants ? $this->entries->findSubtreeIds($entry->id) : [$entry->id]);
    }

    public function countUsages(TaxonomyEntry $entry): int
    {
        return $this->assignments->countContents([$entry->id]);
    }

    public function usageCounts(array $entryIds): array
    {
        return $this->assignments->countByEntry($entryIds);
    }

    public function assign(int $contentId, int $versionNo, int $fieldId, array $entryIds): void
    {
        $this->assignments->replace($contentId, $versionNo, $fieldId, array_keys($this->entries->findByIds($entryIds)));
    }

    public function unassign(int $contentId, int $versionNo, int $fieldId): void
    {
        $this->assignments->delete($fieldId, $versionNo);
    }

    public function assignToContents(TaxonomyEntry $entry, string $fieldIdentifier, array $contentIds): array
    {
        return $this->bulk->apply($entry, $fieldIdentifier, $contentIds, true);
    }

    public function unassignFromContents(TaxonomyEntry $entry, string $fieldIdentifier, array $contentIds): array
    {
        return $this->bulk->apply($entry, $fieldIdentifier, $contentIds, false);
    }
}
