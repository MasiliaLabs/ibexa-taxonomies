<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Exception;

use RuntimeException;

/** The taxonomy is configured, but no content type carries the marker field (`masilia_taxonomy_entry`) that makes it the type of its entries. */
final class TaxonomyNotInstalled extends RuntimeException
{
    public static function forTaxonomy(string $taxonomy): self
    {
        return new self(sprintf('The taxonomy "%s" has no entry content type: add the field "masilia_taxonomy_entry" (taxonomy "%s") to a content type, or run masilia:taxonomies:install %s.', $taxonomy, $taxonomy, $taxonomy));
    }
}
