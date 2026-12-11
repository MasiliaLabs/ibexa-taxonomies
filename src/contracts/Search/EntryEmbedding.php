<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Search;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Embedding;

/**
 * The vector of a text, to be compared with the vectors of the taxonomy entries (an EmbeddingQuery on the Solr 9 index, with the
 * setting masilia_taxonomy.search.index_embeddings on): the entries nearest in meaning are the ones found. The query limit is the
 * number of entries asked for.
 */
final class EntryEmbedding extends Embedding
{
    /**
     * @param float[]   $value           the vector of the text, made by the model that indexed the entries
     * @param list<int> $contentTypeIds  only the entries of these content types (the taxonomy asked for): the nearest ones are chosen among them
     */
    public function __construct(array $value, public readonly array $contentTypeIds = [])
    {
        parent::__construct($value);
    }
}
