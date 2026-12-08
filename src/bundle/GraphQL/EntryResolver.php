<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\GraphQL;

use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\Value;

/**
 * Resolves what a taxonomy field holds, and the parent of an entry, for the GraphQL schema (see MasiliaTaxonomy.types.yaml).
 *
 * @internal
 */
final class EntryResolver
{
    public function __construct(private readonly TaxonomyServiceInterface $taxonomies, private readonly ContentService $contentService)
    {
    }

    /** @return list<TaxonomyEntry> the entries of the field, in the order they were chosen */
    public function resolveEntries(?Field $field): array
    {
        if ($field === null || !$field->value instanceof Value || $field->value->entryIds === []) {
            return [];
        }
        $found = $this->taxonomies->loadEntries($field->value->entryIds);
        $ordered = [];
        foreach ($field->value->entryIds as $id) {
            foreach ($found as $entry) {
                if ($entry->id === $id) {
                    $ordered[] = $entry;
                }
            }
        }

        return $ordered;
    }

    public function resolveParent(TaxonomyEntry $entry): ?TaxonomyEntry
    {
        return $entry->parentId === null ? null : $this->taxonomies->loadEntries([$entry->parentId])[$entry->parentId] ?? null;
    }

    /** @return list<TaxonomyEntry> */
    public function resolveChildren(TaxonomyEntry $entry): array
    {
        return $this->taxonomies->loadChildren($entry);
    }

    /** The content item of the entry. */
    public function resolveContent(TaxonomyEntry $entry): ContentInfo
    {
        return $this->contentService->loadContentInfo($entry->id);
    }

    /** @return list<array{languageCode: string, text: string}> */
    public function resolveNames(TaxonomyEntry $entry): array
    {
        return array_map(static fn (string $language, string $text): array => ['languageCode' => $language, 'text' => $text], array_keys($entry->names), array_values($entry->names));
    }

    /** The name in $language, else the main language of the entry. */
    public function resolveName(TaxonomyEntry $entry, ?string $language): string
    {
        return $entry->getName($language);
    }
}
