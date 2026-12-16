<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Persistence\Content\ContentInfo as PersistenceContentInfo;
use Ibexa\Contracts\Core\Persistence\Content\Handler as PersistenceContentHandler;
use Ibexa\Contracts\Core\Persistence\Content\Location as PersistenceLocation;
use Ibexa\Contracts\Core\Persistence\Handler as PersistenceHandler;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforeCopyContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforeCreateContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforeDeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforePublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\BeforeCopySubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\BeforeCreateLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\BeforeMoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\BeforeTrashEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\TrashEvent;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationCreateStruct;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationList;
use Ibexa\Core\Base\Exceptions\BadStateException;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Search\Common\BackgroundIndexer;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Event\ContentEventsSubscriber;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Scope\ScopeFolders;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\ContentFixtures;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Throwable;

final class ContentEventsSubscriberTest extends TestCase
{
    private const int ENTRY_TYPE = 7;
    private const int OTHER_TYPE = 8;

    private Connection $connection;
    private InMemoryTree $tree;
    private ContentEventsSubscriber $subscriber;
    private ContentService $contents;

    /** @var list<int> the contents handed to the background indexer */
    private array $reindexed = [];

    /** @var array<int, list<int>> the locations below a location (a location has the id of its content here) */
    private array $below = [];

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE ibexa_content (id INTEGER PRIMARY KEY, current_version INT NOT NULL)');
        $this->connection->executeStatement('INSERT INTO ibexa_content (id, current_version) VALUES (900, 1)');
        $this->tree = new InMemoryTree();

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturnCallback(static fn (int $id): ContentType => new ContentType(['identifier' => $id === self::ENTRY_TYPE ? 'taxonomy_entry_tags' : 'article']));
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationChildren')->willReturnCallback(fn (Location $parent): LocationList => new LocationList([
            'locations' => array_map(fn (int $id): Location => $this->location($id, self::ENTRY_TYPE, '/1/2/10/'.$id.'/'), $this->below[$parent->id] ?? []),
            'totalCount' => \count($this->below[$parent->id] ?? []),
        ]));
        $locations->method('loadLocationByRemoteId')->willReturn($this->location(1, 99, '/1/2/10/'));
        $locations->method('loadLocation')->willReturnCallback(fn (int $id): Location => match ($id) {
            10 => $this->location(10, 99, '/1/2/10/'),
            11 => $this->location(11, self::ENTRY_TYPE, '/1/2/10/11/'),
            default => $this->location($id, 99, '/1/3/'.$id.'/'),
        });
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->contents = $this->createStub(ContentService::class);

        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => 'Tags']]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
        $indexer = new class($this->reindexed) implements BackgroundIndexer {
            /** @param list<int> $registered */
            public function __construct(private array &$registered)
            {
            }

            public function registerContent(PersistenceContentInfo $contentInfo): void
            {
                $this->registered[] = $contentInfo->id;
            }

            public function registerLocation(PersistenceLocation $location): void
            {
            }
        };
        $contentHandler = $this->createStub(PersistenceContentHandler::class);
        $contentHandler->method('loadContentInfo')->willReturnCallback(static fn (int $id): PersistenceContentInfo => new PersistenceContentInfo(['id' => $id]));
        $persistence = $this->createStub(PersistenceHandler::class);
        $persistence->method('contentHandler')->willReturn($contentHandler);
        $reindexer = new EntryReindexer(new AssignmentGateway($this->connection), $indexer, $persistence);
        $this->subscriber = new ContentEventsSubscriber($configuration, $this->tree, new AssignmentGateway($this->connection), $this->contents, $types, $locations, $repository, $reindexer, EntryParentSyncTest::gateway($this->connection), new ScopeFolders($configuration, $locations, $repository));
    }

    private function info(int $id, int $type): ContentInfo
    {
        return new ContentInfo(['id' => $id, 'contentTypeId' => $type, 'mainLocationId' => $id, 'status' => ContentInfo::STATUS_PUBLISHED]);
    }

    private function location(int $id, int $type, string $path): Location
    {
        return new Location(['id' => $id, 'pathString' => $path, 'contentInfo' => $this->info($id, $type)]);
    }

    /** What the subscriber refuses with, or null when it lets the operation through. */
    private function refusal(callable $operation): ?Throwable
    {
        try {
            $operation();
        } catch (BadStateException|InvalidArgumentException $refused) {
            return $refused;
        }

        return null;
    }

    public function testAnEntryContentCannotBeCopiedOrGivenASecondLocation(): void
    {
        $entry = $this->info(5, self::ENTRY_TYPE);
        $create = new LocationCreateStruct();

        foreach ([
            fn () => $this->subscriber->onBeforeCopy(new BeforeCopyContentEvent($entry, $create)),
            fn () => $this->subscriber->onBeforeCopySubtree(new BeforeCopySubtreeEvent($this->location(5, self::ENTRY_TYPE, '/1/2/10/5/'), $this->location(3, 99, '/1/3/'))),
            fn () => $this->subscriber->onBeforeCreateLocation(new BeforeCreateLocationEvent($entry, $create)),
        ] as $operation) {
            self::assertInstanceOf(BadStateException::class, $this->refusal($operation), 'the operation must be refused');
        }
    }

    public function testAnEntryIsOnlyMadeBelowItsFolder(): void
    {
        $struct = fn (string $type): \Ibexa\Core\Repository\Values\Content\ContentCreateStruct => new \Ibexa\Core\Repository\Values\Content\ContentCreateStruct(['contentType' => new ContentType(['identifier' => $type])]);
        $at = static fn (int $parent): LocationCreateStruct => new LocationCreateStruct(['parentLocationId' => $parent]);

        // The folder itself and an entry below it are fine; an article anywhere is not our business.
        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeCreate(new BeforeCreateContentEvent($struct('taxonomy_entry_tags'), [$at(10)]))));
        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeCreate(new BeforeCreateContentEvent($struct('taxonomy_entry_tags'), [$at(11)]))));
        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeCreate(new BeforeCreateContentEvent($struct('article'), [$at(3)]))));

        foreach ([[$at(3)], []] as $structs) {
            self::assertInstanceOf(BadStateException::class, $this->refusal(fn () => $this->subscriber->onBeforeCreate(new BeforeCreateContentEvent($struct('taxonomy_entry_tags'), $structs))), 'an entry outside its folder must be refused');
        }
    }

    public function testOtherContentsAreLeftAlone(): void
    {
        $article = $this->info(6, self::OTHER_TYPE);

        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeTrash(new BeforeTrashEvent($this->location(6, self::OTHER_TYPE, '/1/2/6/')))));
        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeCopy(new BeforeCopyContentEvent($article, new LocationCreateStruct()))));
        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeCreateLocation(new BeforeCreateLocationEvent($article, new LocationCreateStruct()))));
        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeMove(new BeforeMoveSubtreeEvent($this->location(6, self::OTHER_TYPE, '/1/2/6/'), $this->location(3, 99, '/1/3/')))));
    }

    public function testAnEntryMovesInsideItsTaxonomyAndNotOutOfIt(): void
    {
        $entry = $this->location(5, self::ENTRY_TYPE, '/1/2/10/5/');

        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeMove(new BeforeMoveSubtreeEvent($entry, $this->location(10, 99, '/1/2/10/')))));
        self::assertNull($this->refusal(fn () => $this->subscriber->onBeforeMove(new BeforeMoveSubtreeEvent($entry, $this->location(8, self::ENTRY_TYPE, '/1/2/10/8/')))));

        $this->expectException(BadStateException::class);
        $this->subscriber->onBeforeMove(new BeforeMoveSubtreeEvent($entry, $this->location(3, 99, '/1/3/')));
    }

    public function testPublishingNeedsAFreeValidIdentifier(): void
    {
        $taken = $this->tree->create('tags', 'taken', ['eng-GB' => 'Taken'], 'eng-GB', null, [], null, null);
        $this->contents->method('loadContentByVersionInfo')->willReturnCallback(fn (VersionInfo $v) => match ($v->getContentInfo()->id) {
            $taken => ContentFixtures::content($taken, 'taken', ['eng-GB' => 'Taken']),
            501 => ContentFixtures::content(501, 'taken', ['eng-GB' => 'Another']),
            502 => ContentFixtures::content(502, 'bad identifier!', ['eng-GB' => 'Bad']),
            default => ContentFixtures::content($v->getContentInfo()->id, 'fresh', ['eng-GB' => 'Fresh']),
        });
        $publish = fn (int $id) => $this->subscriber->onBeforePublish(new BeforePublishVersionEvent(new VersionInfo(['contentInfo' => $this->info($id, self::ENTRY_TYPE)]), []));

        self::assertNull($this->refusal(fn () => $publish($taken)));
        self::assertNull($this->refusal(fn () => $publish(503)));

        foreach ([501, 502] as $id) {
            self::assertInstanceOf(InvalidArgumentException::class, $this->refusal(fn () => $publish($id)), "content $id must be refused");
        }
    }

    public function testDeletingAnEntryContentRemovesTheAssignmentsOfItsSubtree(): void
    {
        $parent = $this->tree->create('tags', 'parent', ['eng-GB' => 'Parent'], 'eng-GB', null, [], null, null);
        $child = $this->tree->create('tags', 'child', ['eng-GB' => 'Child'], 'eng-GB', $parent, [], null, null);
        $hidden = 777; // below the parent too, but hidden: the reader does not know it
        $keep = $this->tree->create('tags', 'keep', ['eng-GB' => 'Keep'], 'eng-GB', null, [], null, null);
        $this->below = [$parent => [$child, $hidden], $hidden => [778]];
        $gateway = new AssignmentGateway($this->connection);
        $gateway->replace(900, 1, 1, [$parent, $child, $hidden, 778, $keep]);

        $info = $this->info($parent, self::ENTRY_TYPE);
        $this->subscriber->onBeforeDelete(new BeforeDeleteContentEvent($info));
        $this->subscriber->onDelete(new DeleteContentEvent([], $info));

        self::assertSame([$keep], $gateway->findEntryIds(1, 1), 'the hidden entry and what is below it go too');
        self::assertSame([900], $this->reindexed, 'the content that used them is indexed again, once');
        // The note of what goes is forgotten once used.
        $this->subscriber->onDelete(new DeleteContentEvent([], $info));
        self::assertSame([$keep], $gateway->findEntryIds(1, 1));
    }

    public function testDeletingAnotherContentRemovesNothing(): void
    {
        $keep = $this->tree->create('tags', 'keep', ['eng-GB' => 'Keep'], 'eng-GB', null, [], null, null);
        $gateway = new AssignmentGateway($this->connection);
        $gateway->replace(900, 1, 1, [$keep]);

        $info = $this->info(6, self::OTHER_TYPE);
        $this->subscriber->onBeforeDelete(new BeforeDeleteContentEvent($info));
        $this->subscriber->onDelete(new DeleteContentEvent([], $info));

        self::assertSame([$keep], $gateway->findEntryIds(1, 1));
    }

    public function testTrashingAnEntryContentRemovesTheAssignmentsOfItsSubtree(): void
    {
        $parent = $this->tree->create('tags', 'parent', ['eng-GB' => 'Parent'], 'eng-GB', null, [], null, null);
        $child = $this->tree->create('tags', 'child', ['eng-GB' => 'Child'], 'eng-GB', $parent, [], null, null);
        $keep = $this->tree->create('tags', 'keep', ['eng-GB' => 'Keep'], 'eng-GB', null, [], null, null);
        $this->below = [$parent => [$child, 777]]; // 777 is hidden: the reader does not know it
        $gateway = new AssignmentGateway($this->connection);
        $gateway->replace(900, 1, 1, [$parent, $child, 777, $keep]);

        $location = $this->location($parent, self::ENTRY_TYPE, '/1/2/10/'.$parent.'/');
        $this->subscriber->onBeforeTrash(new BeforeTrashEvent($location));
        self::assertSame([$parent, $child, 777, $keep], $gateway->findEntryIds(1, 1), 'nothing goes before the trash is done');
        $this->subscriber->onTrash(new TrashEvent(null, $location));

        self::assertSame([$keep], $gateway->findEntryIds(1, 1));
        self::assertSame([900], $this->reindexed);
    }

    public function testTrashingAnotherContentRemovesNothing(): void
    {
        $keep = $this->tree->create('tags', 'keep', ['eng-GB' => 'Keep'], 'eng-GB', null, [], null, null);
        $gateway = new AssignmentGateway($this->connection);
        $gateway->replace(900, 1, 1, [$keep]);

        $location = $this->location(6, self::OTHER_TYPE, '/1/2/6/');
        $this->subscriber->onBeforeTrash(new BeforeTrashEvent($location));
        $this->subscriber->onTrash(new TrashEvent(null, $location));

        self::assertSame([$keep], $gateway->findEntryIds(1, 1));
        self::assertSame([], $this->reindexed);
    }
}
