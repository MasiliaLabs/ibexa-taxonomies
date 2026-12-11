<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\FieldType\Indexable;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Contracts\Core\Search;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;

/**
 * What a search index knows of a taxonomy field: the entries (value), the entries and all their ancestors (subtree: a search
 * "in this category" finds what is in its sub-categories), the first name to sort, every name for the full text.
 *
 * @internal
 */
final readonly class AssignmentSearchField implements Indexable
{
    public function __construct(private TaxonomyServiceInterface $taxonomies)
    {
    }

    public function getIndexData(Field $field, FieldDefinition $fieldDefinition): array
    {
        $ids = \is_array($field->value->externalData) ? array_values(array_map(intval(...), $field->value->externalData)) : [];
        $entries = $this->taxonomies->loadEntries($ids);

        $subtree = [];
        $names = [];
        foreach ($entries as $entry) {
            $subtree = [...$subtree, ...$entry->path, $entry->id];
            $names = [...$names, ...array_values($entry->names)];
        }

        return [
            new Search\Field('value', $ids, new Search\FieldType\MultipleIntegerField()),
            new Search\Field('subtree', array_values(array_unique($subtree)), new Search\FieldType\MultipleIntegerField()),
            new Search\Field('sort_value', $names === [] ? '' : mb_strtolower($names[0]), new Search\FieldType\StringField()),
            new Search\Field('fulltext', $names, new Search\FieldType\FullTextField()),
        ];
    }

    public function getIndexDefinition(): array
    {
        return [
            'value' => new Search\FieldType\MultipleIntegerField(),
            'subtree' => new Search\FieldType\MultipleIntegerField(),
            'sort_value' => new Search\FieldType\StringField(),
        ];
    }

    public function getDefaultMatchField(): string
    {
        return 'value';
    }

    public function getDefaultSortField(): string
    {
        return 'sort_value';
    }
}
