<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;

/** Several entries of a taxonomy (tags): the field type of "tags" fields. @internal */
final class AssignmentType extends AbstractAssignmentType
{
    public const string IDENTIFIER = 'masilia_taxonomy_entry_assignment';

    public function getFieldTypeIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    protected function limit(FieldDefinition $fieldDefinition): int
    {
        return (int) ($fieldDefinition->getFieldSettings()['maxEntries'] ?? 0);
    }
}
