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
use Ibexa\Contracts\Core\Repository\Events\Content\BeforePublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\MoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Ibexa\Core\Search\Common\BackgroundIndexer;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Event\ContentEventsSubscriber;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Persistence\EntryParentGateway;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Config\Definition\Processor;

/**
 * The parent that the marker field holds follows the location tree: written after a move and a publish, moved to when the editor changed it
 * in the form, refused when it is not an entry of the taxonomy or is below the entry itself.
 */
final class EntryParentSyncTest extends TestCase
{
    private const int ENTRY_TYPE = 7;

    /** The folder of the taxonomy has the location 1 (path /1/2/10/); the entries are below it. */
    private const string FOLDER_PATH = '/1/2/10/';

    private Connection $connection;
    private EntryParentGateway $parents;
    private InMemoryTree $tree;
    private ContentEventsSubscriber $subscriber;
    private ContentService $contents;

    /** @var list<array{0: int, 1: int}> the moves done: location id, new parent location id */
    private array $moves = [];

    /** @var list<int> the contents handed to the background indexer */
    private array $reindexed = [];

    /** @var array<int, Content> the content a version of which is loaded, by content id */
    private array $loaded = [];

    /** The gateway on a connection that has the tables it reads (also used by the other tests of the subscriber). */
    public static function gateway(Connection $connection): EntryParentGateway
    {
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS ibexa_content (id INTEGER PRIMARY KEY, current_version INT NOT NULL)');
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS ibexa_content_field (id INTEGER PRIMARY KEY AUTOINCREMENT, version INT NOT NULL, contentobject_id INT NOT NULL, data_type_string TEXT NOT NULL, data_int INT NULL)');

        return new EntryParentGateway($connection, new TagAwareAdapter(new ArrayAdapter()));
    }

    private function location(int $id, int $contentId, string $path, int $parent = 1): Location
    {
        return new Location(['id' => $id, 'parentLocationId' => $parent, 'pathString' => $path, 'contentInfo' => new ContentInfo(['id' => $contentId, 'contentTypeId' => self::ENTRY_TYPE, 'mainLocationId' => $id])]);
    }

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->parents = self::gateway($this->connection);
        $this->tree = new InMemoryTree();
        // the entries 100 and 101 (ids start at 100): the parent the content is below in the tree, and another entry
        $this->tree->create('tags', 'parent', ['eng-GB' => 'Parent'], 'eng-GB', null, [], null, null);
        $this->tree->create('tags', 'other', ['eng-GB' => 'Other'], 'eng-GB', null, [], null, null);

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturn(new ContentType(['identifier' => 'taxonomy_entry_tags']));
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturn($this->location(1, 1, self::FOLDER_PATH, 0));
        // location 100 is the entry 100 below the folder; any other location is the entry itself, a child of 100
        $locations->method('loadLocation')->willReturnCallback(fn (int $id): Location => match ($id) {
            1 => $this->location(1, 1, self::FOLDER_PATH, 0),
            100 => $this->location(100, 100, self::FOLDER_PATH.'100/', 1),
            default => $this->location($id, $id, self::FOLDER_PATH.'100/'.$id.'/', 100),
        });
        $locations->method('moveSubtree')->willReturnCallback(function (Location $location, Location $target): void {
            $this->moves[] = [$location->id, $target->id];
        });
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->contents = $this->createStub(ContentService::class);
        $this->contents->method('loadContentByVersionInfo')->willReturnCallback(fn (VersionInfo $version): Content => $this->loaded[$version->getContentInfo()->id]);
        $this->contents->method('loadContentInfo')->willReturnCallback(static fn (int $id): ContentInfo => new ContentInfo(['id' => $id, 'mainLocationId' => $id]));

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
        $this->subscriber = new ContentEventsSubscriber($configuration, $this->tree, new AssignmentGateway($this->connection), $this->contents, $types, $locations, $repository, new EntryReindexer(new AssignmentGateway($this->connection), $indexer, $persistence), $this->parents);
    }

    /** A published entry content whose marker field holds this parent. */
    private function stored(int $contentId, ?int $parent): void
    {
        $this->connection->executeStatement('INSERT INTO ibexa_content (id, current_version) VALUES (:id, 1)', ['id' => $contentId]);
        $this->connection->insert('ibexa_content_field', ['version' => 1, 'contentobject_id' => $contentId, 'data_type_string' => 'masilia_taxonomy_entry', 'data_int' => $parent]);
        $this->connection->insert('ibexa_content_field', ['version' => 2, 'contentobject_id' => $contentId, 'data_type_string' => 'masilia_taxonomy_entry', 'data_int' => 999]);
    }

    private function content(int $id, ?int $parent, bool $published): Content
    {
        $info = new ContentInfo(['id' => $id, 'contentTypeId' => self::ENTRY_TYPE, 'mainLocationId' => $id, 'mainLanguageCode' => 'eng-GB', 'remoteId' => 'remote-'.$id, 'status' => $published ? ContentInfo::STATUS_PUBLISHED : ContentInfo::STATUS_DRAFT]);

        return new Content([
            'versionInfo' => new VersionInfo(['contentInfo' => $info]),
            'contentType' => new ContentType(['identifier' => 'taxonomy_entry_tags', 'fieldDefinitions' => new FieldDefinitionCollection([new FieldDefinition(['identifier' => 'taxonomy_entry', 'fieldTypeIdentifier' => 'masilia_taxonomy_entry'])])]),
            'internalFields' => [new Field(['id' => 1, 'fieldDefIdentifier' => 'taxonomy_entry', 'languageCode' => 'eng-GB', 'value' => new EntryMarkerValue('entry-'.$id, $parent)])],
        ]);
    }

    /** A publish of the content: the event before (the check, what was stored) and the one after. */
    private function publish(Content $content): void
    {
        $this->loaded[$content->contentInfo->id] = $content;
        $this->subscriber->onBeforePublish(new BeforePublishVersionEvent($content->versionInfo, []));
        $this->subscriber->onPublish(new PublishVersionEvent($content, $content->versionInfo, []));
    }

    public function testTheGatewayReadsAndWritesTheParentOfThePublishedVersionOnly(): void
    {
        $this->stored(20, 100);
        self::assertSame(100, $this->parents->find(20));
        self::assertSame([20 => 100], $this->parents->findAll());

        $this->parents->update(20, null);
        self::assertNull($this->parents->find(20));
        $this->parents->update(20, 12);
        self::assertSame(12, $this->parents->find(20));
        self::assertSame(999, (int) $this->connection->fetchOne('SELECT data_int FROM ibexa_content_field WHERE contentobject_id = 20 AND version = 2'), 'another version is left alone');
        self::assertNull($this->parents->find(21));
    }

    public function testAMovedEntryTakesTheNewParentOrNoneAtTheRoot(): void
    {
        $this->stored(20, 100);

        $this->subscriber->onMove(new MoveSubtreeEvent($this->location(20, 20, self::FOLDER_PATH.'20/', 1), $this->location(1, 1, self::FOLDER_PATH, 0)));
        self::assertNull($this->parents->find(20), 'moved to the folder: a root');

        $this->subscriber->onMove(new MoveSubtreeEvent($this->location(20, 20, self::FOLDER_PATH.'100/20/', 100), $this->location(100, 100, self::FOLDER_PATH.'100/', 1)));
        self::assertSame(100, $this->parents->find(20));
        self::assertContains(20, $this->reindexed);
    }

    public function testAPublishKeepsTheParentOfTheLocationWhenTheEditorDidNotChangeIt(): void
    {
        $this->stored(20, 100);
        // the entry is below 100 in the tree; the field says the same
        $this->publish($this->content(20, 100, true));
        self::assertSame([], $this->moves);
        self::assertSame(100, $this->parents->find(20));

        // a stale copy that nobody touched: the location is the truth, the copy is corrected
        $this->parents->update(20, 101);
        $this->publish($this->content(20, 101, true));
        self::assertSame([], $this->moves);
        self::assertSame(100, $this->parents->find(20));
    }

    public function testAnEditorWhoChangesTheParentInTheFormMovesTheEntry(): void
    {
        $this->stored(20, 100);
        $this->publish($this->content(20, null, true));

        self::assertSame([[20, 1]], $this->moves, 'moved to the folder: the editor chose no parent');
        self::assertNull($this->parents->find(20));
        self::assertContains(20, $this->reindexed);
    }

    public function testANewEntryTakesTheParentOfItsLocation(): void
    {
        $this->connection->executeStatement('INSERT INTO ibexa_content (id, current_version) VALUES (30, 1)');
        $this->connection->insert('ibexa_content_field', ['version' => 1, 'contentobject_id' => 30, 'data_type_string' => 'masilia_taxonomy_entry', 'data_int' => null]);

        // first publish: nothing counts as changed, even though the form held no parent
        $this->publish($this->content(30, null, false));

        self::assertSame([], $this->moves);
        self::assertSame(100, $this->parents->find(30), 'the location of the new entry is below 100');
    }

    public function testAParentMustBeAnEntryOfTheTaxonomyAndNotBelowTheEntryItself(): void
    {
        $root = $this->tree->create('tags', 'root', ['eng-GB' => 'Root'], 'eng-GB', null, [], null, null);
        $child = $this->tree->create('tags', 'child', ['eng-GB' => 'Child'], 'eng-GB', $root, [], null, null);
        $before = function (int $id, ?int $parent): void {
            $content = $this->content($id, $parent, true);
            $this->loaded[$id] = $content;
            $this->subscriber->onBeforePublish(new BeforePublishVersionEvent($content->versionInfo, []));
        };

        foreach ([[$root, $child, 'below itself'], [$root, $root, 'itself'], [$child, 9999, 'not an entry']] as [$id, $parent, $why]) {
            try {
                $before($id, $parent);
                self::fail("a parent that is $why must be refused");
            } catch (InvalidArgumentException) {
            }
        }
        $before($child, $root);
        self::assertTrue(true, 'the real parent is fine');
    }
}
