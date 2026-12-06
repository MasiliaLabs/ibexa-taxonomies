<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

/** An entry given to a version of a content, through one field. */
final readonly class TaxonomyEntryAssignment
{
    public function __construct(
        public int $entryId,
        public int $contentId,
        public int $versionNo,
        public int $fieldId,
    ) {
    }
}
