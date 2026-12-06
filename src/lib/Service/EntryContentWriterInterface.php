<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Service;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/**
 * Makes, changes, moves and deletes the content item of an entry. The row of the tree follows by itself: publishing or deleting the
 * content is what the synchronisation (ContentEventsSubscriber) listens to.
 *
 * What the content type has no field for (an icon, a colour, a description, an image) cannot go in the content: it is returned, as
 * columns of the row, for the caller to keep there.
 *
 * @internal
 */
interface EntryContentWriterInterface
{
    /**
     * @param array<string, string> $names
     * @param array<string, string> $descriptions
     *
     * @return array{contentId: int, rowValues: array<string, mixed>}
     */
    public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $icon, ?string $color): array;

    /**
     * A null argument is left as it is; $imageContentId 0 takes the image off.
     *
     * @param array<string, string>|null $names
     * @param array<string, string>|null $descriptions
     *
     * @return array<string, mixed> the columns of the row to change, for what the content type has no field for
     */
    public function update(TaxonomyEntry $entry, ?string $identifier, ?array $names, ?array $descriptions, ?int $imageContentId, ?string $icon, ?string $color): array;

    /** The parent of the entry becomes $parentId (null: the top). */
    public function setParent(TaxonomyEntry $entry, ?int $parentId): void;

    /** Deletes the content (its descendants' contents and the rows follow). */
    public function delete(int $contentId): void;
}
