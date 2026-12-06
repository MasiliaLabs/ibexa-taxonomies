<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

/** What is null is left as it is. */
final class TaxonomyEntryUpdateStruct
{
    /**
     * @param array<string, string>|null $names        the name per language code: replaces all the names
     * @param array<string, string>|null $descriptions the description per language code: replaces all the descriptions
     * @param int|null                   $imageContentId the id of the image content; 0 takes the image off
     */
    public function __construct(
        public ?string $identifier = null,
        public ?array $names = null,
        public ?string $icon = null,
        public ?string $color = null,
        public ?array $descriptions = null,
        public ?int $imageContentId = null,
    ) {
    }
}
