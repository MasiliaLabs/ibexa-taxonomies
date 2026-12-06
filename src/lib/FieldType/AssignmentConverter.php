<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Core\Persistence\Legacy\Content\FieldValue\Converter;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldDefinition;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldValue;

/** What of the field goes in the columns of ibexa_content_field and ibexa_content_type_field_definition. @internal */
final class AssignmentConverter implements Converter
{
    public function toStorageValue(FieldValue $value, StorageFieldValue $storageFieldValue): void
    {
        $storageFieldValue->sortKeyString = (string) $value->sortKey;
    }

    public function toFieldValue(StorageFieldValue $value, FieldValue $fieldValue): void
    {
        $fieldValue->data = null;
        $fieldValue->sortKey = $value->sortKeyString;
    }

    public function toStorageFieldDefinition(FieldDefinition $fieldDef, StorageFieldDefinition $storageDef): void
    {
        $settings = $fieldDef->fieldTypeConstraints->fieldSettings ?? [];
        $storageDef->dataText1 = (string) ($settings['taxonomy'] ?? '');
        $storageDef->dataInt1 = (int) ($settings['maxEntries'] ?? 0);
        $storageDef->dataInt2 = (int) ($settings['rootEntryId'] ?? 0);
    }

    public function toFieldDefinition(StorageFieldDefinition $storageDef, FieldDefinition $fieldDef): void
    {
        $fieldDef->fieldTypeConstraints->fieldSettings = [
            'taxonomy' => $storageDef->dataText1,
            'maxEntries' => (int) $storageDef->dataInt1,
            'rootEntryId' => (int) $storageDef->dataInt2,
        ];
    }

    public function getIndexColumn(): string
    {
        return 'sort_key_string';
    }
}
