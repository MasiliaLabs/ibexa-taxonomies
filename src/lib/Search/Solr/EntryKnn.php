<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Solr;

use Ibexa\Contracts\Core\Search\FieldType\EmbeddingFieldFactory;
use Ibexa\Core\Search\Common\FieldNameGenerator;
use Masilia\Contracts\IbexaTaxonomies\Search\EntryEmbedding;

/**
 * The "knn" query of Solr for the vector of an entry embedding, shared by the filter that picks the nearest entries and the sort that
 * orders them.
 *
 * @internal
 */
final class EntryKnn
{
    public function __construct(
        private readonly FieldNameGenerator $fieldNameGenerator,
        private readonly EmbeddingFieldFactory $fieldFactory,
    ) {
    }

    /** `{!knn ...}`, with the vector as the value `v`. */
    public function query(EntryEmbedding $embedding, int $limit): string
    {
        $field = $this->fieldNameGenerator->getTypedName(EntryEmbeddingFieldMapper::FIELD, $this->fieldFactory->create());
        $preFilter = $embedding->contentTypeIds === [] ? '' : sprintf(' preFilter="content_type_id_id:(%s)"', implode(' OR ', array_map('intval', $embedding->contentTypeIds)));
        $vector = implode(',', array_map(static fn (float $v): string => rtrim(rtrim(sprintf('%.8F', $v), '0'), '.'), $embedding->getValue()));

        return sprintf("{!knn f=%s topK=%d%s v='[%s]'}", $field, max(1, $limit), $preFilter, $vector);
    }
}
