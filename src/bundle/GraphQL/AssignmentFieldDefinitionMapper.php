<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\GraphQL;

use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Contracts\GraphQL\Schema\Domain\Content\Mapper\FieldDefinition\FieldDefinitionMapper;
use Ibexa\GraphQL\Schema\Domain\Content\Mapper\FieldDefinition\DecoratingFieldDefinitionMapper;

/**
 * Gives the fields of the taxonomy field type a GraphQL type: a list of entries (MasiliaTaxonomyEntry) instead of the generic text.
 *
 * @internal
 */
final class AssignmentFieldDefinitionMapper extends DecoratingFieldDefinitionMapper implements FieldDefinitionMapper
{
    private const string FIELD_TYPE = 'masilia_taxonomy_entry_assignment';

    public function mapToFieldValueType(FieldDefinition $fieldDefinition): ?string
    {
        return $this->canMap($fieldDefinition) ? '[MasiliaTaxonomyEntry]' : parent::mapToFieldValueType($fieldDefinition);
    }

    public function mapToFieldValueResolver(FieldDefinition $fieldDefinition): ?string
    {
        return $this->canMap($fieldDefinition) ? '@=query("MasiliaTaxonomyEntries", field)' : parent::mapToFieldValueResolver($fieldDefinition);
    }

    public function getFieldTypeIdentifier(): string
    {
        return '';
    }

    protected function canMap(FieldDefinition $fieldDefinition): bool
    {
        return $fieldDefinition->fieldTypeIdentifier === self::FIELD_TYPE;
    }
}
