<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Values;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/** A new entry: answered with 201. @internal */
final readonly class CreatedTaxonomyEntry
{
    public function __construct(public TaxonomyEntry $entry)
    {
    }
}
