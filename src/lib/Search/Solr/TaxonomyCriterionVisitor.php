<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Solr;

use Ibexa\Contracts\Core\Persistence\Content\Type\Handler as ContentTypeHandler;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Contracts\Solr\Query\CriterionVisitor;
use Ibexa\Core\Search\Common\FieldNameResolver;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyEntryId;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomySubtree;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;

/**
 * TaxonomyEntryId and TaxonomySubtree for Solr: the entry ids indexed by the field types ("value": the entries, "subtree": the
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
    ) {
    }

    public function canVisit(CriterionInterface $criterion): bool
    {
        return $criterion instanceof TaxonomyEntryId;
    }

    public function visit(CriterionInterface $criterion, ?CriterionVisitor $subVisitor = null): string
    {
        \assert($criterion instanceof TaxonomyEntryId);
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
}
