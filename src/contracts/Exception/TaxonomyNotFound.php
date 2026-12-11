<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Exception;

use RuntimeException;

final class TaxonomyNotFound extends RuntimeException
{
    public static function named(string $taxonomy): self
    {
        return new self(sprintf('The taxonomy "%s" is not configured.', $taxonomy));
    }
}
