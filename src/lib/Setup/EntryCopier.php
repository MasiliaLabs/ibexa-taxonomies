<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Setup;

use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;

/**
 * Makes a copy of an entry (identifier, names, descriptions, image) in a taxonomy and a site, under the given parent: what the commands that move
 * entries around (to the sites, to another taxonomy) do for each entry they keep.
 *
 * @internal
 */
final readonly class EntryCopier
{
    public function __construct(private TaxonomyServiceInterface $taxonomies)
    {
    }

    /** @return int the id of the copy */
    public function copy(TaxonomyEntry $entry, string $taxonomy, ?string $scope, ?int $parentId): int
    {
        return $this->taxonomies->createEntry(new TaxonomyEntryCreateStruct(
            $taxonomy,
            $entry->identifier,
            $entry->names,
            $entry->mainLanguageCode,
            $parentId,
            null,
            $entry->descriptions,
            $entry->imageContentId,
            $scope,
        ))->id;
    }
}
