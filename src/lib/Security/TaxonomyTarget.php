<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Security;

/**
 * What a permission check on a whole taxonomy is made against: the Taxonomy limitation reads the name from it (it does the same with
 * an entry or a create struct, which have a `taxonomy` too).
 *
 * @internal
 */
final readonly class TaxonomyTarget
{
    public function __construct(public string $taxonomy)
    {
    }
}
