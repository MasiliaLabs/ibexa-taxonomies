<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\FieldType\Value as SPIValue;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Base\Exceptions\InvalidArgumentType;
use Ibexa\Core\FieldType\FieldType;
use Ibexa\Core\FieldType\ValidationError;
use Ibexa\Core\FieldType\Value as BaseValue;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * The field that makes a content type the type of the entries of a taxonomy: put it on a content type, choose the taxonomy in its settings,
 * and the contents of that type are the entries of that taxonomy. It holds no data and no parent (the hierarchy is the location tree), and the
 * content form does not show it (it has no form mapper).
 *
 * @internal
 */
final class EntryMarkerType extends FieldType
{
    public const string IDENTIFIER = 'masilia_taxonomy_entry';

    protected $settingsSchema = [
        'taxonomy' => ['type' => 'string', 'default' => ''],
    ];

    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
        // A field added in the content type editor starts with settings that must be valid: the first taxonomy.
        $this->settingsSchema['taxonomy']['default'] = $configuration->getTaxonomies()[0] ?? '';
    }

    public function getFieldTypeIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getName(SPIValue $value, FieldDefinition $fieldDefinition, string $languageCode): string
    {
        return '';
    }

    public function getEmptyValue(): EntryMarkerValue
    {
        return new EntryMarkerValue();
    }

    public function isEmptyValue(SPIValue $value): bool
    {
        return true;
    }

    protected function createValueFromInput($inputValue)
    {
        return $inputValue === null || $inputValue === [] ? new EntryMarkerValue() : $inputValue;
    }

    /** Ibexa expects the value of `...\\Type` to be `...\\Value`: here it is the value of the marker. */
    protected static function checkValueType($value): void
    {
        if (!$value instanceof EntryMarkerValue) {
            throw new InvalidArgumentType('$value', EntryMarkerValue::class, $value);
        }
    }

    protected function checkValueStructure(BaseValue $value): void
    {
        // Nothing to check: there is no data.
    }

    protected function getSortInfo(BaseValue $value): string
    {
        return '';
    }

    public function fromHash($hash): EntryMarkerValue
    {
        return new EntryMarkerValue();
    }

    public function toHash(SPIValue $value): null
    {
        return null;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /** One marker per content type: a type is the entry type of one taxonomy. */
    public function isSingular(): bool
    {
        return true;
    }

    public function toPersistenceValue(SPIValue $value): FieldValue
    {
        return new FieldValue(['data' => null, 'externalData' => null, 'sortKey' => '']);
    }

    public function fromPersistenceValue(FieldValue $fieldValue): EntryMarkerValue
    {
        return new EntryMarkerValue();
    }

    public function validateFieldSettings($fieldSettings): array
    {
        $errors = [];
        foreach ($fieldSettings as $key => $setting) {
            if ($key !== 'taxonomy') {
                $errors[] = new ValidationError("Setting '%setting%' is unknown", null, ['%setting%' => $key], "[$key]");
                continue;
            }
            if (!\is_string($setting) || !$this->configuration->hasTaxonomy($setting)) {
                $errors[] = new ValidationError("FieldType '%fieldType%' expects setting '%setting%' to be the name of a configured taxonomy", null, ['%fieldType%' => self::IDENTIFIER, '%setting%' => $key], "[$key]");
            }
        }

        return $errors;
    }
}
