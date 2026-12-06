<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Values;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/** The entries of a taxonomy, for the REST API. @internal */
final readonly class TaxonomyEntryList
{
    /** @param list<TaxonomyEntry> $entries */
    public function __construct(public string $taxonomy, public array $entries)
    {
    }
}
