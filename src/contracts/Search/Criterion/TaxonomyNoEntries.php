<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Search\Criterion;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator\Specifications;

/**
 * The contents that have a taxonomy field and no entry in it. With a field identifier, that field is empty; without, the content has
 * no entry in any of its taxonomy fields. A content type with no taxonomy field is never found.
 */
final class TaxonomyNoEntries extends Criterion
{
    public function __construct(?string $fieldIdentifier = null)
    {
        parent::__construct($fieldIdentifier, null, true);
    }

    public function getSpecifications(): array
    {
        return [new Specifications(Operator::EQ, Specifications::FORMAT_SINGLE, Specifications::TYPE_BOOLEAN)];
    }
}
