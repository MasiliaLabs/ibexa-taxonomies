<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Setup;

use InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Tree\EntryReader;

/**
 * Moves an entry to another taxonomy (an entry cannot change its content type): a copy is made in the target taxonomy, in the same site and with
 * the same identifier, or an entry that is already there is taken (a merge); the contents then have that entry in the field of the target
 * taxonomy of their type, and the original is deleted. Run it again and the original is gone: there is nothing to do.
 *
 * @internal
 */
final readonly class EntryMover
{
    public function __construct(
        private EntryReader $entries,
        private TaxonomyServiceInterface $taxonomies,
        private AssignmentGateway $assignments,
        private EntryCopier $copier,
    ) {
    }

    /**
     * @param callable(int): ?int              $definitionOf   the id of the field of the target taxonomy on the type of a content, null when the type has none
     * @param (callable(list<int>): void)|null $afterMove      told the contents that now have other entries (to refresh caches and the index)
     * @param string|null                      $intoIdentifier the identifier of an entry of the target taxonomy that takes the contents (a merge); null: a copy with the identifier of the entry
     *
     * @return array{contents: list<int>, rows: int, dropped: int, created: bool}
     */
    public function move(TaxonomyEntry $source, string $targetTaxonomy, ?string $intoIdentifier, callable $definitionOf, bool $dryRun, ?callable $afterMove = null): array
    {
        if ($source->taxonomy === $targetTaxonomy) {
            throw new InvalidArgumentException(sprintf('The entry "%s" is already in "%s".', $source->identifier, $targetTaxonomy));
        }
        if ($source->parentId !== null && $intoIdentifier === null) {
            // The copy would go to the top of its site and lose its place: put it under an entry of the target by hand, or merge it (`into`).
            throw new InvalidArgumentException(sprintf('The entry "%s" has a parent: it cannot be copied to "%s" without it (merge it into an entry with `into`).', $source->identifier, $targetTaxonomy));
        }
        if ($this->entries->subtreeIds($source) !== [$source->id]) {
            throw new InvalidArgumentException(sprintf('The entry "%s" has entries below it: move them first.', $source->identifier));
        }

        $rows = $this->assignments->rowsOfEntry($source->id);
        $definitions = [];
        $without = [];
        foreach (array_unique(array_column($rows, 'content_id')) as $contentId) {
            $definitions[$contentId] = $definitionOf($contentId);
            if ($definitions[$contentId] === null) {
                $without[] = $contentId;
            }
        }
        if ($without !== []) {
            throw new InvalidArgumentException(sprintf('The type of the content(s) %s has no field for the taxonomy "%s".', implode(', ', $without), $targetTaxonomy));
        }

        $target = $this->entries->findInScope($targetTaxonomy, $intoIdentifier ?? $source->identifier, $source->scope);
        if ($intoIdentifier !== null && $target === null) {
            throw new InvalidArgumentException(sprintf('There is no entry "%s" in "%s" to take the contents of "%s".', $intoIdentifier, $targetTaxonomy, $source->identifier));
        }
        $created = $target === null;
        $moved = 0;
        $dropped = 0;
        $contents = array_values(array_unique(array_column($rows, 'content_id')));

        if (!$dryRun) {
            $targetId = $target->id ?? $this->copier->copy($source, $targetTaxonomy, $source->scope, null);
            foreach ($rows as $row) {
                $fieldId = $this->assignments->siblingFieldId($row['field_id'], $row['version_no'], (int) $definitions[$row['content_id']]);
                if ($fieldId !== null && $this->assignments->moveRow($source->id, $row['content_id'], $row['version_no'], $row['field_id'], $targetId, $fieldId)) {
                    ++$moved;
                    continue;
                }
                if ($fieldId === null) {
                    $this->assignments->dropRow($source->id, $row['content_id'], $row['version_no'], $row['field_id']);
                }
                ++$dropped;
            }
            if ($afterMove !== null && $contents !== []) {
                $afterMove($contents);
            }
            $this->taxonomies->deleteEntry($source);
        } else {
            $moved = \count($rows);
        }

        return ['contents' => $contents, 'rows' => $moved, 'dropped' => $dropped, 'created' => $created];
    }
}
