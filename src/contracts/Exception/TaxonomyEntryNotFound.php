<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Exception;

use RuntimeException;

final class TaxonomyEntryNotFound extends RuntimeException
{
    public static function withId(int $id): self
    {
        return new self(sprintf('The taxonomy entry %d does not exist.', $id));
    }

    public static function withIdentifier(string $taxonomy, string $identifier): self
    {
        return new self(sprintf('The taxonomy "%s" has no entry "%s".', $taxonomy, $identifier));
    }
}
