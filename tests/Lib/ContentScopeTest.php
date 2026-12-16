<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Location;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteReader;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class ContentScopeTest extends TestCase
{
    private function scope(bool $withSites = true): ContentScope
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => [
            'tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']],
            'categories' => 'Categories',
        ]]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocation')->willReturnCallback(static fn (int $id): Location => new Location(['id' => $id, 'pathString' => match ($id) {
            100 => '/1/2/62/100/',
            200 => '/1/2/795/200/',
            default => '/1/2/900/'.$id.'/',
        }]));
        // The content 5 is in two sites (its main location is in the first), the content 6 only in the second.
        $locations->method('loadLocations')->willReturnCallback(static fn (ContentInfo $info): array => match ($info->id) {
            5 => [new Location(['id' => 100, 'pathString' => '/1/2/62/100/']), new Location(['id' => 200, 'pathString' => '/1/2/795/200/']), new Location(['id' => 300, 'pathString' => '/1/2/900/300/'])],
            default => [],
        });
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $reader = $this->createStub(SiteReader::class);
        $reader->method('list')->willReturn([
            new Site('site_a_group', 'A', SiteStatus::Active, 62, 'standard', []),
            new Site('site_b_group', 'B', SiteStatus::Active, 795, 'standard', []),
            new Site('regain_group', 'R', SiteStatus::Active, 900, 'standard', []),
        ]);

        return new ContentScope($configuration, $locations, $repository, $withSites ? $reader : null);
    }

    public function testTheSiteWhoseRootIsAboveTheContentIsItsScope(): void
    {
        $scope = $this->scope();

        self::assertSame('site_a_group', $scope->scopeOfContent('tags', new ContentInfo(['id' => 1, 'mainLocationId' => 100])));
        self::assertSame('site_b_group', $scope->scopeOfLocationId('tags', 200));
        self::assertNull($scope->scopeOfLocationId('tags', 300), 'a site that the taxonomy has no scope for');
        self::assertNull($scope->scopeOfContent('tags', new ContentInfo(['id' => 2, 'mainLocationId' => null])));
        self::assertNull($scope->scopeOfLocationId('categories', 100), 'a global taxonomy has no scope');
    }

    public function testWithoutTheSitesPackageThereIsNoAnswer(): void
    {
        self::assertNull($this->scope(false)->scopeOfLocationId('tags', 100));
    }

    public function testAContentWithLocationsInSeveralSitesHasThemAllTheMainOneFirst(): void
    {
        $scope = $this->scope();

        self::assertSame(['site_a_group', 'site_b_group'], $scope->scopesOfContent('tags', new ContentInfo(['id' => 5, 'mainLocationId' => 100])), 'a site the taxonomy has no scope for is left out');
        self::assertSame(['site_b_group', 'site_a_group'], $scope->scopesOfContent('tags', new ContentInfo(['id' => 5, 'mainLocationId' => 200])));
        self::assertSame(['site_a_group'], $scope->scopesOfContent('tags', new ContentInfo(['id' => 6, 'mainLocationId' => 100])));
        self::assertSame([], $scope->scopesOfContent('tags', new ContentInfo(['id' => 7, 'mainLocationId' => null])));
        self::assertSame([], $scope->scopesOfContent('categories', new ContentInfo(['id' => 5, 'mainLocationId' => 100])), 'a global taxonomy has no scope');
        self::assertSame(['site_b_group', 'site_a_group'], $scope->scopesOfLocationIds('tags', [200, 100, 300]), 'the sites of the places a new content is made under');
    }
}
