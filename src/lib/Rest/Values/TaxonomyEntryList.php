<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Values;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/** A list of taxonomy entries for the REST API: where it was read from (its href), and how many there are in all when it is a page. @internal */
final readonly class TaxonomyEntryList
{
    /**
     * @param list<TaxonomyEntry>  $entries
     * @param array<string, mixed> $routeParameters
     */
    public function __construct(
        public array $entries,
        public string $route,
        public array $routeParameters,
        public ?int $total = null,
    ) {
    }
}
