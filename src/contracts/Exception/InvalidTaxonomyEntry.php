<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Exception;

use InvalidArgumentException;

/** The entry breaks a rule of its taxonomy: a name or an identifier already used, a move into itself, a wrong taxonomy. */
final class InvalidTaxonomyEntry extends InvalidArgumentException
{
}
