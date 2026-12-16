<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Security;

/**
 * What a permission check on a taxonomy is made against: the Taxonomy limitation reads the name from it (it does the same with an entry
 * or a create struct, which have a `taxonomy` and a `scope` too). Without a scope it asks about the taxonomy as a whole: a role limited to
 * one site passes it (it can see the taxonomy); with a scope, about the entries of that site.
 *
 * @internal
 */
final readonly class TaxonomyTarget
{
    /** The scope to ask about the entries that are in no site (below the folder of a taxonomy that has sites): only a role of the whole taxonomy covers them. */
    public const string NO_SCOPE = '';

    public function __construct(public string $taxonomy, public ?string $scope = null)
    {
    }
}
