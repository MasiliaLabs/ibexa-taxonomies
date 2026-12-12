<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

/**
 * Which content type holds the entries of a taxonomy: the one that carries the field `masilia_taxonomy_entry`, whose setting names the
 * taxonomy. The content type says it, not the configuration.
 *
 * @internal
 */
interface EntryTypeResolver
{
    /** @return array<string, list<string>> the identifiers of the content types that carry the marker, by taxonomy (more than one is a mistake `check` reports) */
    public function map(): array;

    /** The content type of the entries of a taxonomy, or null when no type carries the marker for it. */
    public function typeOf(string $taxonomy): ?string;

    /** The taxonomy whose entries are contents of this type, or null when the type has no marker. */
    public function taxonomyOf(string $contentTypeIdentifier): ?string;

    /** Forget what was read: a content type changed. */
    public function purge(): void;
}
