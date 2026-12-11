<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Solr;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Embedding;
use Ibexa\Contracts\Solr\Query\EmbeddingVisitor;
use Masilia\Contracts\IbexaTaxonomies\Search\EntryEmbedding;

/**
 * The nearest entries of a vector: a "knn" query of Solr on the field that EntryEmbeddingFieldMapper indexes, among the entries of the
 * content types asked for (a pre-filter, so the nearest ones are chosen among those and not among every vector of the index). The
 * entries come in no order: sort by EntrySimilarity.
 *
 * @internal
 */
final class EntryEmbeddingVisitor extends EmbeddingVisitor
{
    public function __construct(private readonly EntryKnn $knn)
    {
    }

    public function canVisit(Embedding $embedding): bool
    {
        return $embedding instanceof EntryEmbedding;
    }

    public function visit(Embedding $embedding, int $limit): string
    {
        \assert($embedding instanceof EntryEmbedding);

        return $this->knn->query($embedding, $limit);
    }
}
