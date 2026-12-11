<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Legacy;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\CriteriaConverter;
use Ibexa\Core\Search\Legacy\Content\Common\Gateway\CriterionHandler;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyEntryId;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyNoEntries;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomySubtree;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Tree\EntryReader;

/**
 * TaxonomyEntryId, TaxonomySubtree and TaxonomyNoEntries for the legacy search engine: the contents (by their published version) that have the entries,
 * read from masilia_taxonomy_assignments.
 *
 * @internal
 */
final class TaxonomyCriterionHandler extends CriterionHandler
{
    public function __construct(Connection $connection, private readonly EntryReader $entries)
    {
        parent::__construct($connection);
    }

    public function accept(CriterionInterface $criterion): bool
    {
        return $criterion instanceof TaxonomyEntryId || $criterion instanceof TaxonomyNoEntries;
    }

    /** @param array<mixed> $languageSettings */
    public function handle(CriteriaConverter $converter, QueryBuilder $queryBuilder, CriterionInterface $criterion, array $languageSettings): string
    {
        if ($criterion instanceof TaxonomyNoEntries) {
            return $this->handleNoEntries($queryBuilder, $criterion);
        }
        \assert($criterion instanceof TaxonomyEntryId);
        $ids = array_values(array_map(intval(...), (array) $criterion->value));

        $sub = $this->assignments();

        if ($criterion instanceof TaxonomySubtree) {
            // The entries and everything below them, from the content tree.
            $all = [];
            foreach ($this->entries->findMany($ids) as $entry) {
                $all = [...$all, ...$this->entries->subtreeIds($entry)];
            }
            $ids = array_values(array_unique($all));
        }
        $sub->where($sub->expr()->in('ta.entry_id', $queryBuilder->createNamedParameter($ids, ArrayParameterType::INTEGER)));

        if ($criterion->target !== null) {
            $this->ofField($sub, $queryBuilder->createNamedParameter($criterion->target));
        }

        return $queryBuilder->expr()->in('c.id', $sub->getSQL());
    }

    /** The contents of a type that has the taxonomy field (the one named, or any) and that have no entry in it (in any of them). */
    private function handleNoEntries(QueryBuilder $queryBuilder, TaxonomyNoEntries $criterion): string
    {
        $types = $this->connection->createQueryBuilder();
        $types->select('d.content_type_id')
            ->from('ibexa_content_type_field_definition', 'd')
            ->where($types->expr()->eq('d.data_type_string', $queryBuilder->createNamedParameter(AssignmentType::IDENTIFIER)))
            ->andWhere($types->expr()->eq('d.status', 0));
        $filled = $this->assignments();
        if ($criterion->target !== null) {
            $types->andWhere($types->expr()->eq('d.identifier', $queryBuilder->createNamedParameter($criterion->target)));
            $this->ofField($filled, $queryBuilder->createNamedParameter($criterion->target));
        }

        return (string) $queryBuilder->expr()->and(
            $queryBuilder->expr()->in('c.content_type_id', $types->getSQL()),
            $queryBuilder->expr()->notIn('c.id', $filled->getSQL()),
        );
    }

    /** The contents that have an entry, by their published version. */
    private function assignments(): QueryBuilder
    {
        $sub = $this->connection->createQueryBuilder();
        $sub->select('ta.content_id')
            ->from(AssignmentGateway::TABLE, 'ta')
            ->innerJoin('ta', 'ibexa_content', 'tc', 'tc.id = ta.content_id AND tc.current_version = ta.version_no');

        return $sub;
    }

    /** Only the entries of the field with this identifier (a named parameter of the main query). */
    private function ofField(QueryBuilder $sub, string $identifierParameter): void
    {
        $sub->innerJoin('ta', 'ibexa_content_field', 'tf', 'tf.id = ta.field_id AND tf.version = ta.version_no')
            ->innerJoin('tf', 'ibexa_content_type_field_definition', 'td', 'td.id = tf.content_type_field_definition_id AND td.status = 0')
            ->andWhere($sub->expr()->eq('td.identifier', $identifierParameter));
    }
}
