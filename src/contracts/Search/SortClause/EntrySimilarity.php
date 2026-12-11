<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Search\SortClause;

use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause;
use Masilia\Contracts\IbexaTaxonomies\Search\EntryEmbedding;

/**
 * Puts the entries nearest in meaning to a vector first (an EmbeddingQuery alone returns the nearest ones in no order). Give it the
 * embedding of the query and the number of entries the query asks for.
 */
final class EntrySimilarity extends SortClause
{
    public function __construct(
        public readonly EntryEmbedding $embedding,
        public readonly int $limit,
    ) {
        parent::__construct('masilia_taxonomy_entry_similarity', Query::SORT_DESC);
    }
}
