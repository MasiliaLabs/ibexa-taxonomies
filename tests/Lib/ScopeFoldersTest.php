<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Exception;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Scope\ScopeFolders;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class ScopeFoldersTest extends TestCase
{
    private function folders(?LocationService $locations = null): ScopeFolders
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => [
            'tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group', 'site_c_group']],
            'categories' => 'Categories',
        ]]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());

        if ($locations === null) {
            $locations = $this->createStub(LocationService::class);
            $ids = ['taxonomy_tags_site_a_group_folder' => 50, 'taxonomy_tags_site_b_group_folder' => 60];
            // site_c_group has no folder yet
            $locations->method('loadLocationByRemoteId')->willReturnCallback(static fn (string $remoteId): Location => isset($ids[$remoteId]) ? new Location(['id' => $ids[$remoteId]]) : throw new class('no') extends NotFoundException {
                public function __construct(string $message)
                {
                    Exception::__construct($message);
                }
            });
        }

        return new ScopeFolders($configuration, $locations, $repository);
    }

    public function testTheFoldersThatExistAreKnownAndTheOthersLeftOut(): void
    {
        self::assertSame(['site_a_group' => 50, 'site_b_group' => 60], $this->folders()->locationIds('tags'));
        self::assertSame([], $this->folders()->locationIds('categories'));
    }

    public function testTheScopeIsFoundFromThePath(): void
    {
        $folders = $this->folders();

        self::assertSame('site_a_group', $folders->scopeOfPath('tags', '/1/4145/50/100/110/'));
        self::assertSame('site_b_group', $folders->scopeOfPath('tags', '/1/4145/60/'));
        self::assertNull($folders->scopeOfPath('tags', '/1/4145/'), 'the folder of the taxonomy is in no scope');
        self::assertNull($folders->scopeOfPath('tags', '/1/4145/500/'), '500 is not 50');
        self::assertNull($folders->scopeOfPath('categories', '/1/4146/50/'));
    }

    public function testTheScopeOfAContentComesFromItsMainLocationOrFromTheParentsOfItsDraft(): void
    {
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturnCallback(static fn (string $remoteId): Location => new Location(['id' => str_contains($remoteId, 'site_a') ? 50 : 60]));
        $locations->method('loadLocation')->willReturn(new Location(['id' => 100, 'pathString' => '/1/4145/60/100/']));
        $locations->method('loadParentLocationsForDraftContent')->willReturn([new Location(['id' => 50, 'pathString' => '/1/4145/50/'])]);
        $folders = $this->folders($locations);

        self::assertSame('site_b_group', $folders->scopeOfContent('tags', new ContentInfo(['id' => 20, 'mainLocationId' => 100])));
        self::assertSame('site_a_group', $folders->scopeOfContent('tags', new ContentInfo(['id' => 21, 'mainLocationId' => null]), new VersionInfo(['contentInfo' => new ContentInfo(['id' => 21])])));
        self::assertNull($folders->scopeOfContent('tags', new ContentInfo(['id' => 22, 'mainLocationId' => null])), 'a draft with nothing to look at');
        self::assertNull($folders->scopeOfContent('categories', new ContentInfo(['id' => 23, 'mainLocationId' => 100])), 'a global taxonomy has no scope');
    }
}
