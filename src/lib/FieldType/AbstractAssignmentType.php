<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\FieldType\Value as SPIValue;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\FieldType\FieldType;
use Ibexa\Core\FieldType\ValidationError;
use Ibexa\Core\FieldType\Value as BaseValue;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/**
 * The shared behaviour of the two field types that give taxonomy entries to a content: one entry, or several.
 * The value is the list of the entry ids; the ids live in masilia_taxonomy_assignments (external storage).
 *
 * @internal
 */
abstract class AbstractAssignmentType extends FieldType
{
    protected $settingsSchema = [
        'taxonomy' => ['type' => 'string', 'default' => ''],
        'maxEntries' => ['type' => 'int', 'default' => 0],
        'rootEntryId' => ['type' => 'int', 'default' => 0],
    ];

    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
    ) {
        // A field added in the content type editor starts with settings that must be valid: the first taxonomy of the site.
        $this->settingsSchema['taxonomy']['default'] = $configuration->getTaxonomies()[0] ?? '';
    }

    /** How many entries a field may hold: 0 is unlimited. */
    abstract protected function limit(FieldDefinition $fieldDefinition): int;

    public function getName(SPIValue $value, FieldDefinition $fieldDefinition, string $languageCode): string
    {
        \assert($value instanceof Value);
        $names = array_map(static fn (TaxonomyEntry $entry): string => $entry->getName($languageCode), array_values($this->taxonomies->loadEntries($value->entryIds)));

        return implode(', ', $names);
    }

    public function getEmptyValue(): Value
    {
        return new Value();
    }

    public function isEmptyValue(SPIValue $value): bool
    {
        return !$value instanceof Value || $value->entryIds === [];
    }

    protected function createValueFromInput($inputValue)
    {
        if ($inputValue instanceof TaxonomyEntry) {
            $inputValue = [$inputValue->id];
        } elseif (is_scalar($inputValue)) {
            $inputValue = [$inputValue];
        }
        if (\is_array($inputValue) && isset($inputValue['identifiers'])) {
            return $this->fromHash($inputValue);
        }
        if (\is_array($inputValue)) {
            $ids = [];
            foreach ($inputValue as $item) {
                $ids[] = $item instanceof TaxonomyEntry ? $item->id : $item;
            }
            $inputValue = new Value($ids);
        }

        return $inputValue;
    }

    protected function checkValueStructure(BaseValue $value): void
    {
        // Nothing to check: the value makes its ids integers.
    }

    protected function getSortInfo(BaseValue $value): string
    {
        \assert($value instanceof Value);
        $first = $value->entryIds === [] ? null : ($this->taxonomies->loadEntries([$value->entryIds[0]])[$value->entryIds[0]] ?? null);

        return $first === null ? '' : mb_strtolower($first->getName());
    }

    public function fromHash($hash): Value
    {
        if (!\is_array($hash)) {
            return new Value();
        }

        // By identifier, the way a migration names an entry (the ids differ from one environment to the next): {taxonomy: tags, identifiers: [a, b]}.
        if (isset($hash['identifiers'])) {
            return new Value($this->idsOfIdentifiers($hash));
        }

        return new Value($hash['entryIds'] ?? $hash);
    }

    /**
     * @param array<mixed> $hash
     *
     * @return list<int>
     */
    private function idsOfIdentifiers(array $hash): array
    {
        $taxonomy = $hash['taxonomy'] ?? null;
        if (!\is_string($taxonomy) || $taxonomy === '') {
            throw new InvalidArgumentException('$hash', 'The entries are named by identifier: the hash needs the "taxonomy" they belong to.');
        }

        $ids = [];
        foreach ((array) $hash['identifiers'] as $identifier) {
            try {
                $ids[] = $this->taxonomies->loadEntryByIdentifier($taxonomy, (string) $identifier)->id;
            } catch (TaxonomyEntryNotFound) {
                throw new InvalidArgumentException('$hash', sprintf('The taxonomy "%s" has no entry with the identifier "%s".', $taxonomy, (string) $identifier));
            }
        }

        return $ids;
    }

    /** @return list<int> */
    public function toHash(SPIValue $value): array
    {
        \assert($value instanceof Value);

        return $value->entryIds;
    }

    public function isSearchable(): bool
    {
        return true;
    }

    public function toPersistenceValue(SPIValue $value): FieldValue
    {
        \assert($value instanceof Value);

        return new FieldValue([
            'data' => null,
            'externalData' => $value->entryIds,
            'sortKey' => $this->getSortInfo($value),
        ]);
    }

    public function fromPersistenceValue(FieldValue $fieldValue): Value
    {
        return new Value(\is_array($fieldValue->externalData) ? $fieldValue->externalData : []);
    }

    public function validateFieldSettings($fieldSettings): array
    {
        $errors = [];
        foreach ($fieldSettings as $key => $setting) {
            switch ($key) {
                case 'taxonomy':
                    if (!\is_string($setting) || !$this->configuration->hasTaxonomy($setting)) {
                        $errors[] = new ValidationError("FieldType '%fieldType%' expects setting '%setting%' to be the name of a configured taxonomy", null, ['%fieldType%' => $this->getFieldTypeIdentifier(), '%setting%' => $key], "[$key]");
                    }
                    break;
                case 'maxEntries':
                    if (!\is_int($setting) || $setting < 0) {
                        $errors[] = new ValidationError("FieldType '%fieldType%' expects setting '%setting%' to be an integer, 0 or more", null, ['%fieldType%' => $this->getFieldTypeIdentifier(), '%setting%' => $key], "[$key]");
                    }
                    break;
                case 'rootEntryId':
                    if (!\is_int($setting) || $setting < 0) {
                        $errors[] = new ValidationError("FieldType '%fieldType%' expects setting '%setting%' to be the id of an entry, or 0 for the whole taxonomy", null, ['%fieldType%' => $this->getFieldTypeIdentifier(), '%setting%' => $key], "[$key]");
                    } elseif ($setting > 0) {
                        $root = $this->taxonomies->loadEntries([$setting])[$setting] ?? null;
                        $taxonomy = $fieldSettings['taxonomy'] ?? null;
                        if ($root === null || (\is_string($taxonomy) && $root->taxonomy !== $taxonomy)) {
                            $errors[] = new ValidationError("FieldType '%fieldType%' expects setting '%setting%' to be an entry of the taxonomy of the field", null, ['%fieldType%' => $this->getFieldTypeIdentifier(), '%setting%' => $key], "[$key]");
                        }
                    }
                    break;
                default:
                    $errors[] = new ValidationError("Setting '%setting%' is unknown", null, ['%setting%' => $key], "[$key]");
            }
        }

        return $errors;
    }

    public function validate(FieldDefinition $fieldDefinition, SPIValue $fieldValue): array
    {
        \assert($fieldValue instanceof Value);
        if ($fieldValue->entryIds === []) {
            return [];
        }

        $errors = [];
        $taxonomy = (string) ($fieldDefinition->getFieldSettings()['taxonomy'] ?? '');
        $rootId = (int) ($fieldDefinition->getFieldSettings()['rootEntryId'] ?? 0);
        $limit = $this->limit($fieldDefinition);
        if ($limit > 0 && \count($fieldValue->entryIds) > $limit) {
            $errors[] = new ValidationError('At most %max% entries can be chosen.', null, ['%max%' => $limit], 'entryIds');
        }

        $entries = $this->taxonomies->loadEntries($fieldValue->entryIds);
        foreach ($fieldValue->entryIds as $id) {
            if (!isset($entries[$id])) {
                $errors[] = new ValidationError('The taxonomy entry %id% does not exist.', null, ['%id%' => $id], 'entryIds');
            } elseif ($taxonomy !== '' && $entries[$id]->taxonomy !== $taxonomy) {
                $errors[] = new ValidationError('The entry "%name%" does not belong to the taxonomy "%taxonomy%".', null, ['%name%' => $entries[$id]->getName(), '%taxonomy%' => $taxonomy], 'entryIds');
            } elseif (!$entries[$id]->isWithin($rootId)) {
                $errors[] = new ValidationError('The entry "%name%" is not in the branch this field is limited to.', null, ['%name%' => $entries[$id]->getName()], 'entryIds');
            }
        }

        return $errors;
    }
}
