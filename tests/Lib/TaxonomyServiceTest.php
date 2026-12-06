<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyEntryAssignmentService;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class TaxonomyServiceTest extends TestCase
{
    private Connection $connection;
    private TaxonomyService $service;
    private TaxonomyEntryAssignmentService $assignments;

    private object $writer;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_entries (id INTEGER PRIMARY KEY AUTOINCREMENT, taxonomy VARCHAR(100) NOT NULL, identifier VARCHAR(190) NOT NULL, parent_id INT DEFAULT NULL, lft INT NOT NULL DEFAULT 0, rgt INT NOT NULL DEFAULT 0, level INT NOT NULL DEFAULT 1, main_language VARCHAR(20) NOT NULL, names TEXT NOT NULL, icon VARCHAR(80) DEFAULT NULL, color VARCHAR(20) DEFAULT NULL, remote_id VARCHAR(100) DEFAULT NULL, descriptions TEXT DEFAULT NULL, image_content_id INT DEFAULT NULL, content_id INT DEFAULT NULL)');
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE ibexa_content (id INTEGER PRIMARY KEY, current_version INT NOT NULL)');

        $configuration = new class implements TaxonomyConfigurationInterface {
            public function getTaxonomies(): array
            {
                return ['tags', 'categories'];
            }

            public function getSiteTaxonomies(): array
            {
                return $this->getTaxonomies();
            }

            public function hasTaxonomy(string $taxonomy): bool
            {
                return in_array($taxonomy, $this->getTaxonomies(), true);
            }

            public function getLabel(string $taxonomy): string
            {
                return $taxonomy;
            }

            public function getContentType(string $taxonomy): string
            {
                return 'taxonomy_entry';
            }

            public function getParentLocationRemoteId(string $taxonomy): string
            {
                return 'taxonomy_'.$taxonomy.'_folder';
            }

            public function getFieldMapping(string $taxonomy): array
            {
                return ['identifier' => 'identifier', 'parent' => 'parent', 'name' => 'name', 'description' => 'description', 'image' => 'image', 'icon' => 'icon', 'color' => 'color'];
            }

            public function getTaxonomyOfContentType(string $contentTypeIdentifier): ?string
            {
                return $contentTypeIdentifier === 'taxonomy_entry' ? 'tags' : null;
            }
        };

        $entries = new EntryGateway($this->connection);
        $assignments = new AssignmentGateway($this->connection);
        $this->service = new TaxonomyService($entries, $assignments, $configuration, new EventDispatcher());
        $this->assignments = new TaxonomyEntryAssignmentService($assignments, $entries, new \Masilia\IbexaTaxonomies\Service\BulkAssigner($this->createStub(\Ibexa\Contracts\Core\Repository\ContentService::class), $this->createStub(\Ibexa\Contracts\Core\Repository\ContentTypeService::class)));
    }

    private function create(string $identifier, string $name, ?int $parent = null, string $taxonomy = 'tags'): \Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry
    {
        return $this->service->createEntry(new TaxonomyEntryCreateStruct($taxonomy, $identifier, ['eng-GB' => $name], 'eng-GB', $parent));
    }

    public function testTheTreeIsOrderedAndLevelled(): void
    {
        $b = $this->create('b', 'Bravo');
        $a = $this->create('a', 'Alpha');
        $a1 = $this->create('a1', 'Child', $a->id);

        $all = $this->service->loadAllEntries('tags');
        self::assertSame(['a', 'a1', 'b'], array_map(static fn ($e) => $e->identifier, $all));
        self::assertSame([1, 2, 1], array_map(static fn ($e) => $e->level, $all));
        self::assertSame([$a->id], $this->service->loadEntry($a1->id)->path);
        self::assertSame([$a->id, $a1->id], array_map(static fn ($e) => $e->id, $this->service->getPath($this->service->loadEntry($a1->id))));
        self::assertSame(3, $this->service->countAllEntries('tags'));
        self::assertSame([$b->id, $a->id], array_map(static fn ($e) => $e->id, [...$this->service->loadRoots('tags')]) === [$a->id, $b->id] ? [$b->id, $a->id] : []);
    }

    public function testIdentifierAndNameAreUnique(): void
    {
        $this->create('a', 'Alpha');
        $this->expectException(InvalidTaxonomyEntry::class);
        $this->create('a', 'Other');
    }

    public function testASiblingCannotShareAName(): void
    {
        $this->create('a', 'Alpha');
        $this->expectException(InvalidTaxonomyEntry::class);
        $this->create('b', 'ALPHA');
    }

    public function testTheSameNameIsAllowedAtAnotherLevel(): void
    {
        $a = $this->create('a', 'Alpha');
        $child = $this->create('b', 'Alpha', $a->id);
        self::assertSame($a->id, $child->parentId);
    }

    public function testUnknownTaxonomyIsRefused(): void
    {
        $this->expectException(TaxonomyNotFound::class);
        $this->create('a', 'Alpha', null, 'nope');
    }

    public function testMoveRebuildsAndRefusesCycles(): void
    {
        $a = $this->create('a', 'Alpha');
        $b = $this->create('b', 'Bravo');
        $a1 = $this->create('a1', 'Child', $a->id);

        $moved = $this->service->moveEntry($a1, $b);
        self::assertSame($b->id, $moved->parentId);
        self::assertSame([$b->id], $moved->path);
        self::assertSame([], $this->service->loadChildren($a));

        $this->expectException(InvalidTaxonomyEntry::class);
        $this->service->moveEntry($b, $this->service->loadEntry($a1->id));
    }

    public function testUpdateChangesNamesAndReorders(): void
    {
        $a = $this->create('a', 'Alpha');
        $this->create('b', 'Bravo');

        $this->service->updateEntry($a, new TaxonomyEntryUpdateStruct(names: ['eng-GB' => 'Zulu', 'fre-FR' => 'Zoulou'], color: '#fff'));
        $all = $this->service->loadAllEntries('tags');
        self::assertSame(['b', 'a'], array_map(static fn ($e) => $e->identifier, $all));
        self::assertSame('Zoulou', $all[1]->getName('fre-FR'));
        self::assertSame('#fff', $all[1]->color);
    }

    public function testDeleteTakesTheSubtreeAndTheAssignments(): void
    {
        $a = $this->create('a', 'Alpha');
        $a1 = $this->create('a1', 'Child', $a->id);
        $keep = $this->create('k', 'Keep');
        $this->assignments->assign(10, 1, 100, [$a->id, $a1->id, $keep->id]);

        self::assertSame(2, $this->service->deleteEntry($a));
        self::assertSame(1, $this->service->countAllEntries('tags'));
        self::assertSame([$keep->id], array_map(static fn ($e) => $e->id, $this->assignments->loadEntriesOf(10, 1, 100)));
        $this->expectException(TaxonomyEntryNotFound::class);
        $this->service->loadEntry($a1->id);
    }

    public function testAssignmentsReplaceAndFindContents(): void
    {
        $a = $this->create('a', 'Alpha');
        $a1 = $this->create('a1', 'Child', $a->id);
        $this->connection->insert('ibexa_content', ['id' => 10, 'current_version' => 2]);
        $this->connection->insert('ibexa_content', ['id' => 11, 'current_version' => 1]);

        $this->assignments->assign(10, 1, 100, [$a->id]);
        $this->assignments->assign(10, 2, 100, [$a1->id, 9999]);
        $this->assignments->assign(11, 1, 101, [$a->id]);

        self::assertSame([$a1->id], array_map(static fn ($e) => $e->id, $this->assignments->loadEntriesOf(10, 2, 100)));
        self::assertSame([11], $this->assignments->loadContentIds($a));
        self::assertSame([10, 11], $this->assignments->loadContentIds($a, true));
        self::assertSame(1, $this->assignments->countUsages($a));

        $this->assignments->unassign(10, 2, 100);
        self::assertSame([], $this->assignments->loadEntriesOf(10, 2, 100));
    }

    public function testAContentMakesThenUpdatesThenMovesItsEntry(): void
    {
        $climate = $this->create('climate', 'Climate');

        $entry = $this->service->upsertFromContent(501, 'tags', 'energy', ['eng-GB' => 'Energy'], 'eng-GB', null);
        self::assertSame(501, $entry->contentId);
        self::assertSame('energy', $entry->identifier);

        $again = $this->service->upsertFromContent(501, 'tags', 'energy', ['eng-GB' => 'Energy', 'fre-FR' => 'Énergie'], 'eng-GB', $climate->id);
        self::assertSame($entry->id, $again->id, 'the same content keeps the same entry');
        self::assertSame('Énergie', $again->names['fre-FR']);
        self::assertSame($climate->id, $again->parentId);
        self::assertSame(2, $again->level);
    }

    public function testAContentCannotTakeAnIdentifierOrAParentThatIsNotAllowed(): void
    {
        $climate = $this->create('climate', 'Climate');
        $entry = $this->service->upsertFromContent(501, 'tags', 'energy', ['eng-GB' => 'Energy'], 'eng-GB', $climate->id);
        $topic = $this->create('topic', 'Topic', null, 'categories');

        try {
            $this->service->upsertFromContent(502, 'tags', 'energy', ['eng-GB' => 'Other'], 'eng-GB', null);
            self::fail('an identifier of another entry');
        } catch (InvalidTaxonomyEntry) {
            self::addToAssertionCount(1);
        }
        try {
            $this->service->checkContentEntry(null, 'tags', 'fresh', $topic->id);
            self::fail('a parent of another taxonomy');
        } catch (InvalidTaxonomyEntry) {
            self::addToAssertionCount(1);
        }
        try {
            $this->service->checkContentEntry($entry->contentId, 'tags', 'energy', $entry->id);
            self::fail('an entry under itself');
        } catch (InvalidTaxonomyEntry) {
            self::addToAssertionCount(1);
        }
        try {
            $this->service->checkContentEntry($climate->contentId ?? 9999, 'tags', 'climate', $entry->id);
            self::fail('the parent under its own child');
        } catch (InvalidTaxonomyEntry) {
            self::addToAssertionCount(1);
        }
        // Keeping its own identifier is fine.
        $this->service->checkContentEntry($entry->contentId, 'tags', 'energy', $climate->id);
    }

    public function testDeletingTheContentRemovesTheEntryAndWhatIsBelow(): void
    {
        $parent = $this->service->upsertFromContent(601, 'tags', 'parent', ['eng-GB' => 'Parent'], 'eng-GB', null);
        $this->service->upsertFromContent(602, 'tags', 'child', ['eng-GB' => 'Child'], 'eng-GB', $parent->id);

        self::assertSame(2, $this->service->removeForContent(601));
        self::assertSame(0, $this->service->removeForContent(601), 'nothing left');
        $this->expectException(\Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound::class);
        $this->service->loadEntryByIdentifier('tags', 'child');
    }

    /** A service whose entries are contents: the fake writer "publishes" by doing what ContentEventsSubscriber does. */
    private function contentBackedService(): TaxonomyService
    {
        $service = null;
        $entries = new EntryGateway($this->connection);
        $writer = new class($service, $entries) implements \Masilia\IbexaTaxonomies\Service\EntryContentWriterInterface {
            public int $nextContent = 700;
            /** @var list<string> */
            public array $calls = [];

            public function __construct(private ?TaxonomyService &$service, private readonly EntryGateway $entries)
            {
            }

            public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $icon, ?string $color): array
            {
                $this->calls[] = 'create '.$identifier;
                $contentId = $this->nextContent++;
                $this->service->upsertFromContent($contentId, $taxonomy, $identifier, $names, $mainLanguage, $parentId, ['descriptions' => $descriptions]);

                // This content type has no field for the icon, the colour and the image: they go back to the row.
                return ['contentId' => $contentId, 'rowValues' => array_filter(['icon' => $icon, 'color' => $color, 'image_content_id' => $imageContentId])];
            }

            public function update(\Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry $entry, ?string $identifier, ?array $names, ?array $descriptions, ?int $imageContentId, ?string $icon, ?string $color): array
            {
                $this->calls[] = 'update '.$entry->identifier;
                $this->service->upsertFromContent((int) $entry->contentId, $entry->taxonomy, $identifier ?? $entry->identifier, $names ?? $entry->names, $entry->mainLanguageCode, $entry->parentId, $descriptions === null ? [] : ['descriptions' => $descriptions]);

                return [];
            }

            public function setParent(\Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry $entry, ?int $parentId): void
            {
                $this->calls[] = 'setParent '.$entry->identifier;
                $this->service->upsertFromContent((int) $entry->contentId, $entry->taxonomy, $entry->identifier, $entry->names, $entry->mainLanguageCode, $parentId);
            }

            public function delete(int $contentId): void
            {
                $this->calls[] = 'delete '.$contentId;
                $this->service->removeForContent($contentId);
            }
        };

        $configuration = (new \ReflectionProperty($this->service, 'configuration'))->getValue($this->service);
        $service = new TaxonomyService($entries, new AssignmentGateway($this->connection), $configuration, new EventDispatcher(), null, null, $writer);
        $this->writer = $writer;

        return $service;
    }

    public function testWithContentsAnEntryIsMadeChangedMovedAndDeletedThroughItsContent(): void
    {
        $service = $this->contentBackedService();

        $climate = $service->createEntry(new TaxonomyEntryCreateStruct('tags', 'climate', ['eng-GB' => 'Climate'], 'eng-GB', null, 'leaf', '#0a0', 'remote-climate', ['eng-GB' => 'About climate'], 55));
        self::assertNotNull($climate->contentId, 'a new entry has a content');
        self::assertSame('remote-climate', $climate->remoteId);
        self::assertSame('leaf', $climate->icon, 'what the content type has no field for stays in the row');
        self::assertSame(55, $climate->imageContentId);
        self::assertSame(['eng-GB' => 'About climate'], $climate->descriptions);

        $energy = $service->createEntry(new TaxonomyEntryCreateStruct('tags', 'energy', ['eng-GB' => 'Energy'], 'eng-GB'));
        $renamed = $service->updateEntry($energy, new TaxonomyEntryUpdateStruct(null, ['eng-GB' => 'Energy', 'fre-FR' => 'Énergie']));
        self::assertSame('Énergie', $renamed->names['fre-FR']);

        $moved = $service->moveEntry($renamed, $climate);
        self::assertSame($climate->id, $moved->parentId);

        self::assertSame(2, $service->deleteEntry($climate), 'the entry and the one below it');
        self::assertSame(['create climate', 'create energy', 'update energy', 'setParent energy', 'delete '.$climate->contentId], $this->writer->calls);
        $this->expectException(\Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound::class);
        $service->loadEntryByIdentifier('tags', 'energy');
    }

    public function testAnEntryWithoutContentIsStillChangedInItsRow(): void
    {
        $service = $this->contentBackedService();
        $old = $this->create('legacy', 'Legacy');   // a row made before the entries were contents
        self::assertNull($old->contentId);

        $renamed = $service->updateEntry($old, new TaxonomyEntryUpdateStruct(null, ['eng-GB' => 'Legacy renamed']));
        self::assertSame('Legacy renamed', $renamed->names['eng-GB']);
        self::assertSame(1, $service->deleteEntry($renamed));
        self::assertSame([], $this->writer->calls, 'no content was touched');
    }

    private function serviceWith(?\Ibexa\Contracts\Core\Repository\PermissionResolver $permissions, ?\Symfony\Contracts\Cache\TagAwareCacheInterface $cache): TaxonomyService
    {
        $configuration = (new \ReflectionProperty($this->service, 'configuration'))->getValue($this->service);

        return new TaxonomyService(new EntryGateway($this->connection), new AssignmentGateway($this->connection), $configuration, new EventDispatcher(), $permissions, $cache);
    }

    public function testChangesNeedTheManagePermission(): void
    {
        $permissions = $this->createStub(\Ibexa\Contracts\Core\Repository\PermissionResolver::class);
        $permissions->method('canUser')->willReturn(false);

        $this->expectException(\Ibexa\Core\Base\Exceptions\UnauthorizedException::class);
        $this->serviceWith($permissions, null)->createEntry(new TaxonomyEntryCreateStruct('tags', 'x', ['eng-GB' => 'X'], 'eng-GB'));
    }

    public function testTheCacheIsPurgedWhenAnEntryChanges(): void
    {
        $service = $this->serviceWith(null, new \Symfony\Component\Cache\Adapter\TagAwareAdapter(new \Symfony\Component\Cache\Adapter\ArrayAdapter()));
        $entry = $service->createEntry(new TaxonomyEntryCreateStruct('tags', 'cached', ['eng-GB' => 'Cached'], 'eng-GB'));
        self::assertSame('Cached', $service->loadEntry($entry->id)->getName());

        $service->updateEntry($entry, new \Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct(null, ['eng-GB' => 'Renamed']));
        self::assertSame('Renamed', $service->loadEntry($entry->id)->getName());

        $service->deleteEntry($entry);
        $this->expectException(TaxonomyEntryNotFound::class);
        $service->loadEntry($entry->id);
    }

    public function testAFieldLimitedToABranchRefusesEntriesOutsideIt(): void
    {
        $energy = $this->create('energy', 'Energy');
        $solar = $this->create('solar', 'Solar', $energy->id);
        $water = $this->create('water', 'Water');

        $configuration = (new \ReflectionProperty($this->service, 'configuration'))->getValue($this->service);
        $type = new \Masilia\IbexaTaxonomies\FieldType\AssignmentType($this->service, $configuration);
        $definition = new \Ibexa\Core\Repository\Values\ContentType\FieldDefinition(['fieldSettings' => ['taxonomy' => 'tags', 'maxEntries' => 0, 'rootEntryId' => $energy->id]]);

        self::assertSame([], $type->validate($definition, new \Masilia\IbexaTaxonomies\FieldType\Value([$energy->id, $solar->id])));
        self::assertCount(1, $type->validate($definition, new \Masilia\IbexaTaxonomies\FieldType\Value([$water->id])));
        self::assertSame([], $type->validateFieldSettings(['taxonomy' => 'tags', 'rootEntryId' => $energy->id]));
        self::assertCount(1, $type->validateFieldSettings(['taxonomy' => 'categories', 'rootEntryId' => $energy->id]));
    }

    public function testDescriptionAndImageAreKeptAndCanBeCleared(): void
    {
        $entry = $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'described', ['eng-GB' => 'Described'], 'eng-GB', null, null, null, null, ['eng-GB' => ' About it ', 'fre-FR' => ''], 77));
        self::assertSame(['eng-GB' => 'About it'], $entry->descriptions);
        self::assertSame('About it', $entry->getDescription('fre-FR'));
        self::assertSame(77, $entry->imageContentId);

        $updated = $this->service->updateEntry($entry, new TaxonomyEntryUpdateStruct(null, null, null, null, ['fre-FR' => 'À propos'], 0));
        self::assertSame(['fre-FR' => 'À propos'], $updated->descriptions);
        self::assertNull($updated->imageContentId);
    }
}
