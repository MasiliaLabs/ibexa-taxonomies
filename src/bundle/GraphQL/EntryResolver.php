<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\GraphQL;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;

/**
 * Resolves what a taxonomy field holds, and the parent of an entry, for the GraphQL schema (see MasiliaTaxonomy.types.yaml).
 *
 * @internal
 */
final readonly class EntryResolver
{
    /** The most entries a list gives at once. */
    private const int MAX_LIST = 500;

    public function __construct(
        private TaxonomyServiceInterface $taxonomies,
        private ContentService $contentService,
        private TaxonomyConfigurationInterface $configuration,
        private TaxonomyAccess $access,
    ) {
    }

    /**
     * A taxonomy for the `Domain` field of its name (see TaxonomyDomain): null when it is not configured or the user may not read it.
     *
     * @return array{name: string, label: string}|null
     */
    public function resolveTaxonomy(string $name): ?array
    {
        if (!$this->configuration->hasTaxonomy($name) || !$this->access->canRead($name)) {
            return null;
        }

        return ['name' => $name, 'label' => $this->configuration->getLabel($name)];
    }

    /** @param array{name: string, label: string} $taxonomy */
    public function resolveCount(array $taxonomy): int
    {
        return $this->taxonomies->countAllEntries($taxonomy['name'], $this->access->canManage($taxonomy['name']));
    }

    /** @param array{name: string, label: string} $taxonomy */
    public function resolveEntry(array $taxonomy, ?int $id, ?string $identifier): ?TaxonomyEntry
    {
        try {
            $entry = $id !== null ? $this->taxonomies->loadEntry($id) : ($identifier !== null ? $this->taxonomies->loadEntryByIdentifier($taxonomy['name'], $identifier) : null);
        } catch (TaxonomyEntryNotFound) {
            return null;
        }
        if ($entry === null || $entry->taxonomy !== $taxonomy['name'] || (!$this->access->canRead($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE) || ($entry->hidden && !$this->access->canManage($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE)))) {
            return null;
        }

        return $entry;
    }

    /**
     * @param array{name: string, label: string} $taxonomy
     *
     * @return list<TaxonomyEntry>
     */
    public function resolveList(array $taxonomy, ?bool $roots, ?int $offset, ?int $limit): array
    {
        $hidden = $this->access->canManage($taxonomy['name']);
        if ($roots === true) {
            return \array_slice($this->taxonomies->loadRoots($taxonomy['name'], $hidden), max(0, $offset ?? 0), min(self::MAX_LIST, max(1, $limit ?? 100)));
        }

        return $this->taxonomies->loadAllEntries($taxonomy['name'], max(0, $offset ?? 0), min(self::MAX_LIST, max(1, $limit ?? 100)), $hidden);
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
