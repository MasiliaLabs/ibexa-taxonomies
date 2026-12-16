<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Suggestion;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\EmbeddingQuery;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchHit;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchResult;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingConfigurationInterface;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingProviderInterface;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingProviderResolverInterface;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\Search\EntryEmbedding;
use Masilia\Contracts\IbexaTaxonomies\Search\SortClause\EntrySimilarity;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Masilia\IbexaTaxonomies\Suggestion\EntrySuggester;
use Masilia\IbexaTaxonomies\Suggestion\SuggestionUnavailable;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class EntrySuggesterTest extends TestCase
{
    private ?EmbeddingQuery $sent = null;

    /** @param list<int> $hits content ids the search returns, nearest first */
    private function suggester(array $hits, bool $on = true, ?Throwable $searchFails = null, ?TaxonomyConfiguration $configuration = null, ?ScopeResolverInterface $current = null, ?TaxonomyAccess $access = null): EntrySuggester
    {
        $entries = [];
        foreach ([1 => [0, false, [1], null], 2 => [0, false, [1, 2], null], 3 => [0, true, [3], null], 4 => [2, false, [1, 2, 4], null], 5 => [0, false, [5], 'site_a_group'], 6 => [0, false, [6], 'site_b_group']] as $id => [$parent, $hidden, $path, $scope]) {
            $entries[$id] = new TaxonomyEntry($id, 'tags', 'e'.$id, ['eng-GB' => 'Entry '.$id], 'eng-GB', $parent ?: null, \count($path) - 1, $path, hidden: $hidden, scope: $scope);
        }
        $reader = $this->createStub(EntryReader::class);
        $reader->method('findMany')->willReturnCallback(static fn (array $ids): array => array_intersect_key($entries, array_flip($ids)));

        $provider = $this->createStub(EmbeddingProviderInterface::class);
        $provider->method('getEmbedding')->willReturn([0.5, 0.25]);
        $providers = $this->createStub(EmbeddingProviderResolverInterface::class);
        $providers->method('resolve')->willReturn($provider);
        $models = $this->createStub(EmbeddingConfigurationInterface::class);
        $models->method('getDefaultModel')->willReturn(['name' => 'm1', 'dimensions' => 2, 'field_suffix' => '2_dv', 'embedding_provider' => 'masilia_ai']);

        $search = $this->createStub(SearchService::class);
        $search->method('findContent')->willReturnCallback(function (EmbeddingQuery $q) use ($hits, $searchFails): SearchResult {
            $this->sent = $q;
            if ($searchFails !== null) {
                throw $searchFails;
            }

            return new SearchResult(['searchHits' => array_map(static fn (int $id): SearchHit => new SearchHit(['valueObject' => new Content(['versionInfo' => new VersionInfo(['contentInfo' => new ContentInfo(['id' => $id])])])]), $hits)]);
        });

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentTypeByIdentifier')->willReturn(new ContentType(['id' => 305]));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => match ($name) {
            'masilia_taxonomy.search.index_embeddings' => $on,
            'masilia_taxonomy.suggestions.limit' => 3,
            default => null,
        });

        return new EntrySuggester($configuration ?? ConfigurationFactory::tags(), $reader, $providers, $models, $search, $types, $repository, $config, $current, $access);
    }

    private function ids(array $entries): array
    {
        return array_map(static fn (TaxonomyEntry $e): int => $e->id, $entries);
    }

    public function testTheNearestComeFirstAndOnlyTheLimitIsKept(): void
    {
        self::assertSame([2, 1], $this->ids($this->suggester([2, 1, 4])->suggest('tags', 'a text', [], 0, 2)));
    }

    public function testTheQueryIsOnTheEntryTypeAndSortedBySimilarity(): void
    {
        $this->suggester([1])->suggest('tags', 'a text');

        $embedding = $this->sent?->getEmbedding();
        self::assertInstanceOf(EntryEmbedding::class, $embedding);
        self::assertSame([305], $embedding->contentTypeIds);
        self::assertSame([0.5, 0.25], $embedding->getValue());
        self::assertInstanceOf(EntrySimilarity::class, $this->sent->sortClauses[0]);
        // the limit plus what is left out and a margin
        self::assertSame(13, $this->sent->getLimit());
    }

    public function testChosenHiddenAndOutOfBranchEntriesAreLeftOut(): void
    {
        $suggester = $this->suggester([1, 3, 4, 2]);

        self::assertSame([4, 2], $this->ids($suggester->suggest('tags', 'a text', [1], 0, 5)), 'chosen (1) and hidden (3) are left out');
        self::assertSame([4], $this->ids($suggester->suggest('tags', 'a text', [], 4, 5)), 'only the entries within the branch 4');
    }

    public function testAnEmptyTextSuggestsNothingWithoutCallingTheIndex(): void
    {
        $suggester = $this->suggester([1]);

        self::assertSame([], $suggester->suggest('tags', "  \n"));
        self::assertNull($this->sent);
    }

    public function testItNeedsTheSettingAndAKnownTaxonomy(): void
    {
        try {
            $this->suggester([1], false)->suggest('tags', 'a text');
            self::fail('The suggestions are off.');
        } catch (SuggestionUnavailable) {
            self::assertFalse($this->suggester([1], false)->isEnabled());
        }
        $this->expectException(TaxonomyNotFound::class);
        $this->suggester([1])->suggest('nope', 'a text');
    }

    public function testASearchFailureIsReportedAsUnavailable(): void
    {
        $this->expectException(SuggestionUnavailable::class);
        $this->suggester([], true, new RuntimeException('Legacy has no vectors'))->suggest('tags', 'a text');
    }

    public function testTheSuggestionsAreTheEntriesOfTheSiteOfTheContent(): void
    {
        $configuration = ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]);
        $suggester = $this->suggester([5, 6, 1], configuration: $configuration);

        self::assertSame([5], $this->ids($suggester->suggest('tags', 'a text', [], 0, 5, 'site_a_group')));
        self::assertSame([6], $this->ids($suggester->suggest('tags', 'a text', [], 0, 5, 'site_b_group')));
    }

    public function testWithoutASiteTheSiteOfTheSiteaccessIsUsedAndOtherwiseWhatTheUserMayRead(): void
    {
        $configuration = ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]);
        $current = new class implements ScopeResolverInterface {
            public ?string $scope = 'site_b_group';

            public function currentScope(string $taxonomy): ?string
            {
                return $this->scope;
            }
        };
        $suggester = $this->suggester([5, 6, 1], configuration: $configuration, current: $current);
        self::assertSame([6], $this->ids($suggester->suggest('tags', 'a text', [], 0, 5)));

        // The shared admin: no current site; a user who reads site A only sees its entries.
        $current->scope = null;
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $target): bool => $target instanceof TaxonomyTarget && $target->scope === 'site_a_group');
        $suggester = $this->suggester([5, 6, 1], configuration: $configuration, current: $current, access: new TaxonomyAccess($permissions));
        self::assertSame([5], $this->ids($suggester->suggest('tags', 'a text', [], 0, 5)));
    }
}
