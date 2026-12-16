<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Persistence\Content\ContentInfo as PersistenceContentInfo;
use Ibexa\Contracts\Core\Persistence\Content\Handler as PersistenceContentHandler;
use Ibexa\Contracts\Core\Persistence\Content\Location as PersistenceLocation;
use Ibexa\Contracts\Core\Persistence\Handler as PersistenceHandler;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforeCreateContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\BeforeMoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\MoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationCreateStruct;
use Ibexa\Core\Base\Exceptions\BadStateException;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\ContentCreateStruct;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Search\Common\BackgroundIndexer;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Event\ContentEventsSubscriber;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Persistence\EntryParentGateway;
use Masilia\IbexaTaxonomies\Scope\ScopeFolders;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

/**
 * The events of a taxonomy with a folder per site: folder 1 (path /1/10/), the folder of site A (50), of site B (60), an entry of A (100,
 * below 50) and an entry of B (200, below 60).
 */
final class ContentEventsSubscriberScopeTest extends TestCase
{
    private ContentEventsSubscriber $subscriber;
    private EntryParentGateway $parents;

    private function location(int $id, string $path, int $parent, int $contentId): Location
    {
        return new Location(['id' => $id, 'parentLocationId' => $parent, 'pathString' => $path, 'remoteId' => 'r'.$id, 'contentInfo' => new ContentInfo(['id' => $contentId, 'contentTypeId' => 7, 'mainLocationId' => $id])]);
    }

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->parents = EntryParentSyncTest::gateway($connection);

        $all = [
            1 => $this->location(1, '/1/10/', 0, 1),
            50 => $this->location(50, '/1/10/50/', 1, 5),
            60 => $this->location(60, '/1/10/60/', 1, 6),
            100 => $this->location(100, '/1/10/50/100/', 50, 100),
            200 => $this->location(200, '/1/10/60/200/', 60, 200),
        ];
        $remote = ['taxonomy_tags_folder' => 1, 'taxonomy_tags_site_a_group_folder' => 50, 'taxonomy_tags_site_b_group_folder' => 60];
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturnCallback(static fn (string $id): Location => $all[$remote[$id]]);
        $locations->method('loadLocation')->willReturnCallback(static fn (int $id): Location => $all[$id]);
        $this->all = $all;

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturn(new ContentType(['identifier' => 'taxonomy_entry_tags']));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $contents = $this->createStub(ContentService::class);

        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
        $indexer = new class implements BackgroundIndexer {
            public function registerContent(PersistenceContentInfo $contentInfo): void
            {
            }

            public function registerLocation(PersistenceLocation $location): void
            {
            }
        };
        $contentHandler = $this->createStub(PersistenceContentHandler::class);
        $contentHandler->method('loadContentInfo')->willReturnCallback(static fn (int $id): PersistenceContentInfo => new PersistenceContentInfo(['id' => $id]));
        $persistence = $this->createStub(PersistenceHandler::class);
        $persistence->method('contentHandler')->willReturn($contentHandler);
        $gateway = new AssignmentGateway($connection);
        $this->subscriber = new ContentEventsSubscriber($configuration, new InMemoryTree(), $gateway, $contents, $types, $locations, $repository, new EntryReindexer($gateway, $indexer, $persistence), $this->parents, new ScopeFolders($configuration, $locations, $repository));
    }

    /** @var array<int, Location> */
    private array $all = [];

    private function create(int $parentLocationId): void
    {
        $struct = new ContentCreateStruct(['contentType' => new ContentType(['identifier' => 'taxonomy_entry_tags'])]);
        $this->subscriber->onBeforeCreate(new BeforeCreateContentEvent($struct, [new LocationCreateStruct(['parentLocationId' => $parentLocationId])]));
    }

    public function testAnEntryIsMadeBelowTheFolderOfASiteNotBelowTheFolderOfTheTaxonomy(): void
    {
        $this->create(50);
        $this->create(100);

        $this->expectException(BadStateException::class);
        $this->create(1);
    }

    public function testAnEntryCannotMoveToAnotherSite(): void
    {
        $this->subscriber->onBeforeMove(new BeforeMoveSubtreeEvent($this->all[100], $this->all[50]));

        $this->expectException(BadStateException::class);
        $this->subscriber->onBeforeMove(new BeforeMoveSubtreeEvent($this->all[100], $this->all[200]));
    }

    public function testTheFolderOfASiteIsTheTopOfTheTreeForTheStoredParent(): void
    {
        $this->parents->update(100, 999);
        $this->subscriber->onMove(new MoveSubtreeEvent($this->all[100], $this->all[50]));

        self::assertNull($this->parents->find(100), 'moved to the folder of a site: a top entry, no parent');
    }
}
