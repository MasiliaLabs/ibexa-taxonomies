<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Solr;

use Ibexa\Contracts\Core\Persistence\Content as SPIContent;
use Ibexa\Contracts\Core\Persistence\Content\Type\Handler as ContentTypeHandler;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingConfigurationInterface;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingProviderResolverInterface;
use Ibexa\Contracts\Core\Search\Field;
use Ibexa\Contracts\Core\Search\FieldType\EmbeddingFieldFactory;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\Solr\FieldMapper\ContentFieldMapper;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Puts the vector of the meaning of an entry (its names in every language and its descriptions) in the Solr document of the entry,
 * when the setting `masilia_taxonomy.search.index_embeddings` is on: the suggestions of entries for a content compare the text of
 * the content with these vectors. A vector is made again only when the text changes (it is kept by the hash of model and text); an
 * embedding that fails leaves the entry without a vector (a warning is logged) and never stops the indexing.
 *
 * @internal
 */
final class EntryEmbeddingFieldMapper extends ContentFieldMapper
{
    /** The name of the document field: the type of the field adds the suffix of the model ("..._1536_dv"). */
    public const string FIELD = 'masilia_taxonomy_entry_embedding';

    /** What of an entry is embedded at most, in characters (the models cut what is longer anyway). */
    private const int MAX_CHARACTERS = 4000;

    private const int CACHE_SECONDS = 2592000;

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentTypeHandler $contentTypes,
        private readonly EmbeddingProviderResolverInterface $providers,
        private readonly EmbeddingConfigurationInterface $models,
        private readonly EmbeddingFieldFactory $fieldFactory,
        private readonly ConfigResolverInterface $configResolver,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function accept(SPIContent $content): bool
    {
        return $this->configResolver->getParameter('masilia_taxonomy.search.index_embeddings') === true && $this->taxonomyOf($content) !== null;
    }

    public function mapFields(SPIContent $content): array
    {
        $taxonomy = $this->taxonomyOf($content);
        if ($taxonomy === null) {
            return [];
        }

        $text = $this->textOf($content, $taxonomy);
        if ($text === '') {
            return [];
        }

        try {
            $vector = $this->vectorOf($text);
        } catch (Throwable $e) {
            $this->logger->warning('The embedding of the taxonomy entry {id} was not made: {message}', ['id' => $content->versionInfo->contentInfo->id, 'message' => $e->getMessage()]);

            return [];
        }

        return [new Field(self::FIELD, $vector, $this->fieldFactory->create())];
    }

    private function taxonomyOf(SPIContent $content): ?string
    {
        $type = $this->contentTypes->load($content->versionInfo->contentInfo->contentTypeId);

        return $this->configuration->getTaxonomyOfContentType($type->identifier);
    }

    /** The names and the descriptions of the entry in every language, each text once. */
    private function textOf(SPIContent $content, string $taxonomy): string
    {
        $mapping = $this->configuration->getFieldMapping($taxonomy);
        $type = $this->contentTypes->load($content->versionInfo->contentInfo->contentTypeId);
        $identifiers = [];
        foreach ($type->fieldDefinitions as $definition) {
            $identifiers[$definition->id] = $definition->identifier;
        }

        $names = [];
        $descriptions = [];
        foreach ($content->fields as $field) {
            $identifier = $identifiers[$field->fieldDefinitionId] ?? null;
            $value = \is_string($field->value->data) ? trim($field->value->data) : '';
            if ($value === '') {
                continue;
            }
            if ($identifier === $mapping['name']) {
                $names[$field->languageCode] = $value;
            } elseif ($identifier === $mapping['description']) {
                $descriptions[$field->languageCode] = $value;
            }
        }
        ksort($names);
        ksort($descriptions);

        return mb_substr(implode("\n", array_unique([...array_values($names), ...array_values($descriptions)])), 0, self::MAX_CHARACTERS);
    }

    /**
     * @return list<float>
     */
    private function vectorOf(string $text): array
    {
        $model = $this->models->getDefaultModel();
        $item = $this->cache->getItem('masilia_taxonomy.embedding.'.sha1($model['name']."\n".$text));
        if ($item->isHit()) {
            /** @var list<float> $cached */
            $cached = $item->get();

            return $cached;
        }

        $vector = array_values($this->providers->resolve()->getEmbedding($text, $model['name']));
        $this->cache->save($item->set($vector)->expiresAfter(self::CACHE_SECONDS));

        return $vector;
    }
}
