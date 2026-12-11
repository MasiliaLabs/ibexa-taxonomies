<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Solr;

use Ibexa\Contracts\Core\Persistence\Content\Type\Handler as ContentTypeHandler;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Contracts\Solr\Query\CriterionVisitor;
use Ibexa\Contracts\Core\Search\FieldType\BooleanField;
use Ibexa\Core\Search\Common\FieldNameGenerator;
use Ibexa\Core\Search\Common\FieldNameResolver;
use Ibexa\Solr\FieldMapper\ContentTranslationFieldMapper\ContentDocumentEmptyFields;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyEntryId;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyNoEntries;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomySubtree;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;

/**
 * TaxonomyEntryId, TaxonomySubtree and TaxonomyNoEntries for Solr: the entry ids indexed by the field types ("value": the entries, "subtree": the
 * entries and their ancestors), in every content type that has such a field.
 *
 * @internal
 */
final class TaxonomyCriterionVisitor extends CriterionVisitor
{
    private const array FIELD_TYPES = [AssignmentType::IDENTIFIER];

    public function __construct(
        private readonly FieldNameResolver $fieldNameResolver,
        private readonly ContentTypeHandler $contentTypeHandler,
        private readonly FieldNameGenerator $fieldNameGenerator,
    ) {
    }

    public function canVisit(CriterionInterface $criterion): bool
    {
        return $criterion instanceof TaxonomyEntryId || $criterion instanceof TaxonomyNoEntries;
    }

    public function visit(CriterionInterface $criterion, ?CriterionVisitor $subVisitor = null): string
    {
        \assert($criterion instanceof TaxonomyEntryId || $criterion instanceof TaxonomyNoEntries);
        $indexName = $criterion instanceof TaxonomySubtree ? 'subtree' : 'value';

        $identifiers = [];
        /** @var array<string, array<string, array{field_type_identifier: string}>> $map */
        $map = $this->contentTypeHandler->getSearchableFieldMap();
        foreach ($map as $fields) {
            foreach ($fields as $identifier => $definition) {
                if (\in_array($definition['field_type_identifier'], self::FIELD_TYPES, true) && ($criterion->target === null || $criterion->target === $identifier)) {
                    $identifiers[$identifier] = true;
                }
            }
        }

        if ($criterion instanceof TaxonomyNoEntries) {
            return $this->noEntries($criterion, array_keys($identifiers));
        }

        $queries = [];
        foreach (array_keys($identifiers) as $identifier) {
            foreach (self::FIELD_TYPES as $fieldType) {
                foreach (array_keys($this->fieldNameResolver->getFieldTypes($criterion, $identifier, $fieldType, $indexName)) as $solrField) {
                    foreach ((array) $criterion->value as $id) {
                        $queries[] = $solrField.':'.(int) $id;
                    }
                }
            }
        }

        return $queries === [] ? '(NOT *:*)' : '('.implode(' OR ', array_unique($queries)).')';
    }

    /**
     * A taxonomy field that Ibexa indexed as empty (`is_empty`, written for the fields that are not required) and no value in any of
     * them: a content with a second, filled field is not "without entries".
     *
     * @param list<string> $identifiers the taxonomy fields the criterion looks at
     */
    private function noEntries(TaxonomyNoEntries $criterion, array $identifiers): string
    {
        $empty = [];
        $filled = [];
        foreach ($identifiers as $identifier) {
            $empty[] = $this->fieldNameGenerator->getTypedName($this->fieldNameGenerator->getName(ContentDocumentEmptyFields::IS_EMPTY_NAME, $identifier), new BooleanField()).':1';
            foreach (array_keys($this->fieldNameResolver->getFieldTypes($criterion, $identifier, AssignmentType::IDENTIFIER, 'value')) as $solrField) {
                $filled[] = $solrField.':[* TO *]';
            }
        }
        if ($empty === []) {
            return '(NOT *:*)';
        }

        return '(('.implode(' OR ', array_unique($empty)).')'.($filled === [] ? '' : ' AND -('.implode(' OR ', array_unique($filled)).')').')';
    }
}
