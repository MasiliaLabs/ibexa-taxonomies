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
 * and the contents of that type are the entries of that taxonomy. Its value is the data of the entry: the identifier (unique in the
 * taxonomy) and the id of the parent entry. The hierarchy is the location tree, which stays the truth: the parent here is a copy that
 * the package writes on create, publish and move.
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
        return $value instanceof EntryMarkerValue ? $value->identifier : '';
    }

    public function getEmptyValue(): EntryMarkerValue
    {
        return new EntryMarkerValue();
    }

    public function isEmptyValue(SPIValue $value): bool
    {
        return !$value instanceof EntryMarkerValue || $value->identifier === '';
    }

    protected function createValueFromInput($inputValue)
    {
        return match (true) {
            $inputValue === null => new EntryMarkerValue(),
            \is_string($inputValue) => new EntryMarkerValue($inputValue),
            \is_array($inputValue) => $this->fromHash($inputValue),
            default => $inputValue,
        };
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
        if (!$value instanceof EntryMarkerValue) {
            throw new InvalidArgumentType('$value', EntryMarkerValue::class, $value);
        }
        if ($value->parentId !== null && $value->parentId < 1) {
            throw new InvalidArgumentType('$value->parentId', 'a positive id or null', $value->parentId);
        }
    }

    protected function getSortInfo(BaseValue $value): string
    {
        return $value instanceof EntryMarkerValue ? $value->identifier : '';
    }

    /** @param array{identifier?: mixed, parent?: mixed}|mixed $hash */
    public function fromHash($hash): EntryMarkerValue
    {
        if (!\is_array($hash)) {
            return new EntryMarkerValue();
        }
        $parent = $hash['parent'] ?? null;

        return new EntryMarkerValue(trim((string) ($hash['identifier'] ?? '')), is_numeric($parent) && (int) $parent > 0 ? (int) $parent : null);
    }

    /** @return array{identifier: string, parent: int|null}|null */
    public function toHash(SPIValue $value): ?array
    {
        return $value instanceof EntryMarkerValue && !$this->isEmptyValue($value) ? ['identifier' => $value->identifier, 'parent' => $value->parentId] : null;
    }

    /** @return list<ValidationError> */
    public function validate(FieldDefinition $fieldDefinition, SPIValue $fieldValue): array
    {
        if (!$fieldValue instanceof EntryMarkerValue || $this->isEmptyValue($fieldValue)) {
            return [];
        }
        if (preg_match(EntryMarkerValue::IDENTIFIER_PATTERN, $fieldValue->identifier) !== 1) {
            return [new ValidationError('The identifier of an entry is made of lower case letters, digits, hyphens and underscores', null, [], 'identifier')];
        }

        return [];
    }

    public function isSearchable(): bool
    {
        return true;
    }

    /** One marker per content type: a type is the entry type of one taxonomy. */
    public function isSingular(): bool
    {
        return true;
    }

    public function toPersistenceValue(SPIValue $value): FieldValue
    {
        return new FieldValue(['data' => $this->toHash($value), 'externalData' => null, 'sortKey' => $this->getSortInfo($value)]);
    }

    public function fromPersistenceValue(FieldValue $fieldValue): EntryMarkerValue
    {
        return $this->fromHash($fieldValue->data);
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
