<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Legacy;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\CriteriaConverter;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\CriterionHandler;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyEntryId;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomySubtree;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;

/**
 * TaxonomyEntryId and TaxonomySubtree for the legacy search engine: the contents (by their published version) that have the entries,
 * read from masilia_taxonomy_assignments.
 *
 * @internal
 */
final class TaxonomyCriterionHandler extends CriterionHandler
{
    public function accept(CriterionInterface $criterion): bool
    {
        return $criterion instanceof TaxonomyEntryId;
    }

    /** @param array<mixed> $languageSettings */
    public function handle(CriteriaConverter $converter, QueryBuilder $queryBuilder, CriterionInterface $criterion, array $languageSettings): string
    {
        \assert($criterion instanceof TaxonomyEntryId);
        $ids = array_map('intval', (array) $criterion->value);

        $sub = $this->connection->createQueryBuilder();
        $sub->select('ta.content_id')
            ->from(AssignmentGateway::TABLE, 'ta')
            ->innerJoin('ta', 'ibexa_content', 'tc', 'tc.id = ta.content_id AND tc.current_version = ta.version_no');

        if ($criterion instanceof TaxonomySubtree) {
            $sub->innerJoin('ta', EntryGateway::TABLE, 'te', 'te.id = ta.entry_id')
                ->innerJoin('te', EntryGateway::TABLE, 'tr', 'tr.taxonomy = te.taxonomy AND te.lft >= tr.lft AND te.rgt <= tr.rgt')
                ->where($sub->expr()->in('tr.id', $queryBuilder->createNamedParameter($ids, ArrayParameterType::INTEGER)));
        } else {
            $sub->where($sub->expr()->in('ta.entry_id', $queryBuilder->createNamedParameter($ids, ArrayParameterType::INTEGER)));
        }

        if ($criterion->target !== null) {
            $sub->innerJoin('ta', 'ibexa_content_field', 'tf', 'tf.id = ta.field_id AND tf.version = ta.version_no')
                ->innerJoin('tf', 'ibexa_content_type_field_definition', 'td', 'td.id = tf.content_type_field_definition_id AND td.status = 0')
                ->andWhere($sub->expr()->eq('td.identifier', $queryBuilder->createNamedParameter($criterion->target)));
        }

        return $queryBuilder->expr()->in('c.id', $sub->getSQL());
    }
}
