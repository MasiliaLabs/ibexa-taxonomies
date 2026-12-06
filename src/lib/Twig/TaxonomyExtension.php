<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Twig;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * For the templates: the entries of a field of a content, or one entry by identifier.
 *
 * @internal
 */
final class TaxonomyExtension extends AbstractExtension
{
    public function __construct(private readonly TaxonomyServiceInterface $taxonomies)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('masilia_taxonomy_entries', $this->entries(...)),
            new TwigFunction('masilia_taxonomy_entry', $this->entry(...)),
            new TwigFunction('masilia_taxonomy_path', $this->path(...)),
        ];
    }

    /**
     * masilia_taxonomy_entries(content, 'tags') or masilia_taxonomy_entries(field.value).
     *
     * @return list<TaxonomyEntry> in the order the editor chose
     */
    public function entries(mixed $source, ?string $fieldIdentifier = null, ?string $languageCode = null): array
    {
        if ($source instanceof Content) {
            if ($fieldIdentifier === null) {
                return [];
            }
            $source = $source->getField($fieldIdentifier, $languageCode)?->value;
        }
        if (!$source instanceof Value || $source->entryIds === []) {
            return [];
        }
        $ids = $source->entryIds;

        $entries = $this->taxonomies->loadEntries($ids);

        return array_values(array_filter(array_map(static fn (int $id): ?TaxonomyEntry => $entries[$id] ?? null, $ids)));
    }

    public function entry(string $taxonomy, string $identifier): ?TaxonomyEntry
    {
        try {
            return $this->taxonomies->loadEntryByIdentifier($taxonomy, $identifier);
        } catch (TaxonomyEntryNotFound) {
            return null;
        }
    }

    /** @return list<TaxonomyEntry> */
    public function path(TaxonomyEntry $entry): array
    {
        return $this->taxonomies->getPath($entry);
    }
}
