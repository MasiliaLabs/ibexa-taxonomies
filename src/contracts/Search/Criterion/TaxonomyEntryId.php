<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Search\Criterion;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator\Specifications;

/**
 * The contents that have one of these taxonomy entries (and only these: not the entries below them).
 * With a field identifier, only that field counts; without, any taxonomy field.
 */
class TaxonomyEntryId extends Criterion
{
    /** @param int|list<int> $entryIds */
    public function __construct(int|array $entryIds, ?string $fieldIdentifier = null)
    {
        parent::__construct($fieldIdentifier, null, (array) $entryIds);
    }

    public function getSpecifications(): array
    {
        return [new Specifications(Operator::IN, Specifications::FORMAT_ARRAY, Specifications::TYPE_INTEGER)];
    }
}
