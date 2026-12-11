<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Solr;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause;
use Ibexa\Contracts\Solr\Query\SortClauseVisitor;
use Masilia\Contracts\IbexaTaxonomies\Search\SortClause\EntrySimilarity;

/**
 * Orders by how near an entry is to the vector: the score of the same knn query (0 for an entry that is not among the nearest).
 *
 * @internal
 */
final class EntrySimilaritySortVisitor extends SortClauseVisitor
{
    public function __construct(private readonly EntryKnn $knn)
    {
    }

    public function canVisit(SortClause $sortClause): bool
    {
        return $sortClause instanceof EntrySimilarity;
    }

    public function visit(SortClause $sortClause): string
    {
        \assert($sortClause instanceof EntrySimilarity);

        return 'query('.$this->knn->query($sortClause->embedding, $sortClause->limit).', 0)'.$this->getDirection($sortClause);
    }
}
