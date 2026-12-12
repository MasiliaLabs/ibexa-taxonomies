<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\FieldType\Indexable;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Contracts\Core\Search;

/** What a search index knows of the marker: the identifier of the entry and the id of its parent. @internal */
final class EntryMarkerSearchField implements Indexable
{
    public function getIndexData(Field $field, FieldDefinition $fieldDefinition): array
    {
        $data = \is_array($field->value->data) ? $field->value->data : [];
        $identifier = (string) ($data['identifier'] ?? '');

        return [
            new Search\Field('identifier', $identifier, new Search\FieldType\StringField()),
            new Search\Field('parent', isset($data['parent']) ? (int) $data['parent'] : null, new Search\FieldType\IntegerField()),
            new Search\Field('sort_value', mb_strtolower($identifier), new Search\FieldType\StringField()),
        ];
    }

    public function getIndexDefinition(): array
    {
        return [
            'identifier' => new Search\FieldType\StringField(),
            'parent' => new Search\FieldType\IntegerField(),
            'sort_value' => new Search\FieldType\StringField(),
        ];
    }

    public function getDefaultMatchField(): string
    {
        return 'identifier';
    }

    public function getDefaultSortField(): string
    {
        return 'sort_value';
    }
}
