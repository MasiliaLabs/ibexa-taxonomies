<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Security\Limitation;

use Ibexa\Contracts\Core\Repository\Values\User\Limitation;

/** The Taxonomy limitation of a policy: the names of the taxonomies the policy applies to. */
final class TaxonomyLimitation extends Limitation
{
    public const string IDENTIFIER = 'Taxonomy';

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }
}
