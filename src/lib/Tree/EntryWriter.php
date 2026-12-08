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
     * @param int|null              $parentId     the entry the new one goes under (null: the top of the taxonomy)
     *
     * @return int the id of the new entry
     */
    public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $remoteId): int;

    /**
     * A null argument is left as it is; $imageContentId 0 takes the image off.
     *
     * @param array<string, string>|null $names
     * @param array<string, string>|null $descriptions
     */
    public function update(TaxonomyEntry $entry, ?string $identifier, ?array $names, ?array $descriptions, ?int $imageContentId): void;

    /** The entry (with everything below it) goes under $parentId (null: the top of its taxonomy). */
    public function move(TaxonomyEntry $entry, ?int $parentId): void;

    /** Deletes the content of the entry: the contents of the entries below it go with it. */
    public function delete(int $id): void;
}
