<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Masilia\IbexaTaxonomies\Tree\EntryTypeResolver;

/** The marker fields of the content types, as a map given by the test. */
final readonly class FakeEntryTypes implements EntryTypeResolver
{
    /** @param array<string, list<string>> $map the content types that carry the marker, by taxonomy */
    public function __construct(private array $map = [])
    {
    }

    /**
     * Each taxonomy has the content type `taxonomy_entry_<name>`, the name the installer gives it.
     *
     * @param array<array-key, string> $taxonomies
     */
    public static function conventional(array $taxonomies): self
    {
        $map = [];
        foreach ($taxonomies as $taxonomy) {
            $map[$taxonomy] = ['taxonomy_entry_'.$taxonomy];
        }

        return new self($map);
    }

    public function map(): array
    {
        return $this->map;
    }

    public function typeOf(string $taxonomy): ?string
    {
        return $this->map[$taxonomy][0] ?? null;
    }

    public function taxonomyOf(string $contentTypeIdentifier): ?string
    {
        foreach ($this->map as $taxonomy => $types) {
            if (\in_array($contentTypeIdentifier, $types, true)) {
                return $taxonomy;
            }
        }

        return null;
    }

    public function purge(): void
    {
    }
}
