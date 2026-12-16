<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

final class TaxonomyEntryCreateStruct
{
    /**
     * @param array<string, string> $names          the name per language code
     * @param array<string, string> $descriptions   the description per language code
     * @param int|null              $imageContentId the id of the image content (an image of the repository), if any
     * @param string|null           $scope          the scope (site group) of a taxonomy that has entries per site; the scope of the parent, else the one of the current siteaccess, when null
     */
    public function __construct(
        public string $taxonomy,
        public string $identifier,
        public array $names,
        public string $mainLanguageCode,
        public ?int $parentId = null,
        public ?string $remoteId = null,
        public array $descriptions = [],
        public ?int $imageContentId = null,
        public ?string $scope = null,
    ) {
    }
}
