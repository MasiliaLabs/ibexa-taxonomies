<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Search;

use Ibexa\Contracts\Core\Search\Embedding\EmbeddingConfigurationInterface;
use Ibexa\Contracts\Core\Search\FieldType\EmbeddingFieldFactory;
use Ibexa\Core\Search\Common\FieldNameGenerator;
use Masilia\Contracts\IbexaTaxonomies\Search\EntryEmbedding;
use Masilia\Contracts\IbexaTaxonomies\Search\SortClause\EntrySimilarity;
use Masilia\IbexaTaxonomies\Search\Solr\EntryEmbeddingVisitor;
use Masilia\IbexaTaxonomies\Search\Solr\EntryKnn;
use Masilia\IbexaTaxonomies\Search\Solr\EntrySimilaritySortVisitor;
use PHPUnit\Framework\TestCase;

final class EntryKnnTest extends TestCase
{
    private function knn(): EntryKnn
    {
        $models = $this->createStub(EmbeddingConfigurationInterface::class);
        $models->method('getDefaultModelFieldSuffix')->willReturn('1536_dv');

        return new EntryKnn(new FieldNameGenerator([], ['ibexa_dense_vector_']), new EmbeddingFieldFactory($models));
    }

    public function testTheFilterIsAKnnQueryOnTheVectorFieldOfTheEntries(): void
    {
        $visitor = new EntryEmbeddingVisitor($this->knn());
        $embedding = new EntryEmbedding([0.5, 0.25, 1.0], [305, 306]);

        self::assertTrue($visitor->canVisit($embedding));
        self::assertSame(
            "{!knn f=masilia_taxonomy_entry_embedding_1536_dv topK=7 preFilter=\"content_type_id_id:(305 OR 306)\" v='[0.5,0.25,1]'}",
            $visitor->visit($embedding, 7),
        );
    }

    public function testWithoutTypesThereIsNoPreFilter(): void
    {
        self::assertStringNotContainsString('preFilter', (new EntryEmbeddingVisitor($this->knn()))->visit(new EntryEmbedding([0.1]), 3));
    }

    public function testTheSortIsTheScoreOfTheSameQueryDescending(): void
    {
        $visitor = new EntrySimilaritySortVisitor($this->knn());
        $clause = new EntrySimilarity(new EntryEmbedding([0.5], [305]), 13);

        self::assertTrue($visitor->canVisit($clause));
        self::assertSame(
            "query({!knn f=masilia_taxonomy_entry_embedding_1536_dv topK=13 preFilter=\"content_type_id_id:(305)\" v='[0.5]'}, 0) desc",
            $visitor->visit($clause),
        );
    }
}
