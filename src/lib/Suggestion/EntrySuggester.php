<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Suggestion;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\EmbeddingQuery;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingConfigurationInterface;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingProviderResolverInterface;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\Search\EntryEmbedding;
use Masilia\Contracts\IbexaTaxonomies\Search\SortClause\EntrySimilarity;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Throwable;

/**
 * The entries of a taxonomy that a text is nearest to in meaning: the vector of the text (the embedding model of the project) is compared
 * with the vectors that the Solr index holds for the entries (masilia_taxonomy.search.index_embeddings). Entries already chosen, hidden
 * ones and the ones out of the branch of the field are left out; the nearest of the rest come first.
 *
 * @internal
 */
final readonly class EntrySuggester
{
    /** At most this many characters of the text are embedded (the models read about 4 per token). */
    private const int MAX_TEXT = 8000;

    /** The tokens the embedding is bounded to. */
    private const int MAX_TOKENS = 2000;

    /** The nearest neighbours asked for from the index, at most. */
    private const int MAX_CANDIDATES = 100;

    private const int MAX_LIMIT = 20;

    public function __construct(
        private TaxonomyConfigurationInterface $configuration,
        private EntryReader $reader,
        private EmbeddingProviderResolverInterface $providers,
        private EmbeddingConfigurationInterface $models,
        private SearchService $searchService,
        private ContentTypeService $contentTypeService,
        private Repository $repository,
        private ConfigResolverInterface $configResolver,
        private ?ScopeResolverInterface $scopes = null,
        private ?TaxonomyAccess $access = null,
    ) {
    }

    /** Whether the project is set up for suggestions: the entries are indexed with vectors. */
    public function isEnabled(): bool
    {
        return $this->configResolver->getParameter('masilia_taxonomy.search.index_embeddings') === true;
    }

    /**
     * @param list<int>   $excludeIds  entries not to suggest (already chosen, or turned down)
     * @param int         $rootEntryId only the entries of this branch (the branch limit of the field); 0 for all
     * @param string|null $scope       the site, of a taxonomy that has entries per site (default: the current site; none: the sites the user may read)
     *
     * @return list<TaxonomyEntry> the nearest first
     *
     * @throws TaxonomyNotFound
     * @throws SuggestionUnavailable
     */
    public function suggest(string $taxonomy, string $text, array $excludeIds = [], int $rootEntryId = 0, ?int $limit = null, ?string $scope = null): array
    {
        if (!$this->configuration->hasTaxonomy($taxonomy)) {
            throw new TaxonomyNotFound($taxonomy);
        }
        if (!$this->isEnabled()) {
            throw new SuggestionUnavailable('The suggestions are off: set masilia_taxonomy.search.index_embeddings and index the entries.');
        }
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $scoped = $this->configuration->isScoped($taxonomy);
        $scope = $scoped ? ($scope ?? $this->scopes?->currentScope($taxonomy)) : null;

        $limit = max(1, min(self::MAX_LIMIT, $limit ?? (int) $this->configResolver->getParameter('masilia_taxonomy.suggestions.limit')));
        $vector = $this->vectorOf(mb_substr($text, 0, self::MAX_TEXT));
        $typeId = $this->contentTypeService->loadContentTypeByIdentifier($this->configuration->getContentType($taxonomy))->id;

        $candidates = $rootEntryId > 0 ? self::MAX_CANDIDATES : min(self::MAX_CANDIDATES, $limit + \count($excludeIds) + 10);
        $query = new EmbeddingQuery();
        $embedding = new EntryEmbedding($vector, [$typeId]);
        $query->setEmbedding($embedding);
        $query->sortClauses = [new EntrySimilarity($embedding, $candidates)];
        $query->setLimit($candidates);
        $query->setPerformCount(false);

        try {
            $result = $this->repository->sudo(fn () => $this->searchService->findContent($query));
        } catch (Throwable $e) {
            throw new SuggestionUnavailable('The search engine could not compare the text with the entries (it needs Solr 9.8 and the indexed vectors): '.$e->getMessage(), 0, $e);
        }

        $ids = [];
        foreach ($result->searchHits as $hit) {
            $ids[] = $hit->valueObject->id;
        }
        $entries = $this->reader->findMany($ids);

        $suggested = [];
        foreach ($ids as $id) {
            $entry = $entries[$id] ?? null;
            if ($entry === null || $entry->taxonomy !== $taxonomy || $entry->hidden || \in_array($id, $excludeIds, true)) {
                continue;
            }
            if ($rootEntryId > 0 && !$entry->isWithin($rootEntryId)) {
                continue;
            }
            // The entries of the site of the content, or, with no site, the ones of the sites the user may read.
            if ($scoped && ($scope !== null ? $entry->scope !== $scope : !($this->access?->canRead($taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE) ?? true))) {
                continue;
            }
            $suggested[] = $entry;
            if (\count($suggested) === $limit) {
                break;
            }
        }

        return $suggested;
    }

    /** @return list<float> */
    private function vectorOf(string $text): array
    {
        try {
            return array_values($this->providers->resolve()->getEmbedding($text, $this->models->getDefaultModel()['name'], self::MAX_TOKENS));
        } catch (Throwable $e) {
            throw new SuggestionUnavailable('The text could not be turned into a vector: '.$e->getMessage(), 0, $e);
        }
    }
}
