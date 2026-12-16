<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/**
 * Makes, changes, moves and deletes the content item of an entry. The id of an entry is the id of its content; its parent is the
 * entry whose content holds the parent location. The caller has checked who may do it.
 *
 * @internal
 */
interface EntryWriter
{
    /**
     * @param array<string, string> $names        the name per language
     * @param array<string, string> $descriptions the description per language
     * @param int|null              $parentId     the entry the new one goes under (null: the top of the taxonomy, or of its scope)
     * @param string|null           $scope        the scope the entry belongs to; with a parent the parent's scope is the one
     *
     * @return int the id of the new entry
     */
    public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $remoteId, ?string $scope = null): int;

    /**
     * A null argument is left as it is; $imageContentId 0 takes the image off.
     *
     * @param array<string, string>|null $names
     * @param array<string, string>|null $descriptions
     */
    public function update(TaxonomyEntry $entry, ?string $identifier, ?array $names, ?array $descriptions, ?int $imageContentId): void;

    /** The entry (with everything below it) goes under $parentId (null: the top of its taxonomy), after its new siblings. */
    public function move(TaxonomyEntry $entry, ?int $parentId): void;

    /**
     * Sets the order of the children of an entry (null: the top of the taxonomy): they are sorted by priority, and the ids given take
     * the priorities 10, 20, 30… in that order. What is already in place is not written again.
     *
     * @param list<int>   $orderedIds all the children of the parent, in the order wanted
     * @param string|null $scope      the scope the roots belong to (when $parentId is null)
     *
     * @return int how many locations were (or, with $dryRun, would be) changed
     */
    public function order(string $taxonomy, ?int $parentId, array $orderedIds, bool $dryRun = false, ?string $scope = null): int;

    /**
     * Puts an entry last among its siblings and has its own children sorted by priority. Without $force, an entry that already has a
     * priority is left where it is (a new entry made in the content tree has none).
     */
    public function placeLast(int $id, bool $force = false): void;

    /** Deletes the content of the entry: the contents of the entries below it go with it. */
    public function delete(int $id): void;
}
