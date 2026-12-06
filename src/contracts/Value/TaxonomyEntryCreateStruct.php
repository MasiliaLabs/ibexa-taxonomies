<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

final class TaxonomyEntryCreateStruct
{
    /** @param array<string, string> $names the name per language code */
    public function __construct(
        public string $taxonomy,
        public string $identifier,
        public array $names,
        public string $mainLanguageCode,
        public ?int $parentId = null,
        public ?string $icon = null,
        public ?string $color = null,
        public ?string $remoteId = null,
    ) {
    }
}
