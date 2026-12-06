<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

/** What is null is left as it is. */
final class TaxonomyEntryUpdateStruct
{
    /** @param array<string, string>|null $names the name per language code: replaces all the names */
    public function __construct(
        public ?string $identifier = null,
        public ?array $names = null,
        public ?string $icon = null,
        public ?string $color = null,
    ) {
    }
}
