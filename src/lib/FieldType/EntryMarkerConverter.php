<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Core\Persistence\Legacy\Content\FieldValue\Converter;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldDefinition;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldValue;

/** The taxonomy is kept in the field definition; the identifier and the parent in the columns of the field (data_text, data_int, sort_key_string). @internal */
final class EntryMarkerConverter implements Converter
{
    public function toStorageValue(FieldValue $value, StorageFieldValue $storageFieldValue): void
    {
        $data = \is_array($value->data) ? $value->data : [];
        $storageFieldValue->dataText = (string) ($data['identifier'] ?? '');
        $storageFieldValue->dataInt = isset($data['parent']) ? (int) $data['parent'] : null;
        $storageFieldValue->sortKeyString = (string) $value->sortKey;
    }

    public function toFieldValue(StorageFieldValue $value, FieldValue $fieldValue): void
    {
        $fieldValue->data = $value->dataText === '' ? null : ['identifier' => $value->dataText, 'parent' => $value->dataInt !== null && $value->dataInt > 0 ? $value->dataInt : null];
        $fieldValue->sortKey = $value->sortKeyString;
    }

    public function toStorageFieldDefinition(FieldDefinition $fieldDef, StorageFieldDefinition $storageDef): void
    {
        $storageDef->dataText1 = (string) ($fieldDef->fieldTypeConstraints->fieldSettings['taxonomy'] ?? '');
    }

    public function toFieldDefinition(StorageFieldDefinition $storageDef, FieldDefinition $fieldDef): void
    {
        $fieldDef->fieldTypeConstraints->fieldSettings = ['taxonomy' => $storageDef->dataText1];
    }

    public function getIndexColumn(): string
    {
        return 'sort_key_string';
    }
}
