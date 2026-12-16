<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyEntryAssignmentService;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class TaxonomyServiceTest extends TestCase
{
    private Connection $connection;
    private TaxonomyService $service;
    private TaxonomyEntryAssignmentService $assignments;

    private InMemoryTree $tree;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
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

            public function getScopes(string $taxonomy): array
            {
                return [];
            }

            public function isScoped(string $taxonomy): bool
            {
                return false;
            }

            public function getScopeFolderRemoteId(string $taxonomy, string $scope): string
            {
                return 'taxonomy_'.$taxonomy.'_'.$scope.'_folder';
            }

            public function hasEntryType(string $taxonomy): bool
            {
                return true;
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
                return ['identifier' => 'identifier', 'name' => 'name', 'description' => 'description', 'image' => 'image'];
            }

            public function isInMainMenu(string $taxonomy): bool
            {
                return true;
            }

            public function hasAssignedContentTab(string $taxonomy): bool
            {
                return true;
            }

            public function getTaxonomyOfContentType(string $contentTypeIdentifier): ?string
            {
                return $contentTypeIdentifier === 'taxonomy_entry' ? 'tags' : null;
            }
        };

        $this->tree = new InMemoryTree();
        $assignments = new AssignmentGateway($this->connection);
        $this->service = new TaxonomyService($this->tree, $this->tree, $assignments, $configuration, new EventDispatcher());
        $this->assignments = new TaxonomyEntryAssignmentService($assignments, $this->tree, new \Masilia\IbexaTaxonomies\Service\BulkAssigner($this->createStub(\Ibexa\Contracts\Core\Repository\ContentService::class), $this->createStub(\Ibexa\Contracts\Core\Repository\ContentTypeService::class)));
    }

    private function create(string $identifier, string $name, ?int $parent = null, string $taxonomy = 'tags'): \Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry
    {
        return $this->service->createEntry(new TaxonomyEntryCreateStruct($taxonomy, $identifier, ['eng-GB' => $name], 'eng-GB', $parent));
    }

    public function testAHiddenEntryIsLeftOutOfTheListsButStillLoadedAndKeptInTheSubtreeCounts(): void
    {
        $a = $this->create('a', 'A');
        $a1 = $this->create('a1', 'A1', $a->id);
        $this->create('b', 'B');
        $this->tree->hide($a->id);

        self::assertSame(['b'], array_map(static fn ($e): string => $e->identifier, $this->service->loadAllEntries('tags')));
        self::assertSame(['a', 'a1', 'b'], array_map(static fn ($e): string => $e->identifier, $this->service->loadAllEntries('tags', 0, null, true)));
        self::assertSame(1, $this->service->countAllEntries('tags'));
        self::assertSame([], $this->service->loadChildren($this->service->loadEntry($a->id)));
        // What a content was tagged with stays loadable, so it validates and shows after the entry is hidden.
        self::assertTrue($this->service->loadEntry($a1->id)->hidden);
        self::assertSame($a1->id, $this->service->loadEntryByIdentifier('tags', 'a1')->id);
        self::assertArrayHasKey($a->id, $this->service->loadEntries([$a->id]));
        // A name of a hidden sibling is still taken.
        $this->expectException(InvalidTaxonomyEntry::class);
        $this->create('a-bis', 'A');
    }

    public function testTheTreeIsOrderedAndLevelled(): void
    {
        $b = $this->create('b', 'Bravo');
        $a = $this->create('a', 'Alpha');
        $a1 = $this->create('a1', 'Child', $a->id);

        // The order is the one of the creation (priority): b, then a and its child.
        $all = $this->service->loadAllEntries('tags');
        self::assertSame(['b', 'a', 'a1'], array_map(static fn ($e) => $e->identifier, $all));
        self::assertSame([1, 1, 2], array_map(static fn ($e) => $e->level, $all));
        self::assertSame([$a->id], $this->service->loadEntry($a1->id)->path);
        self::assertSame([$a->id, $a1->id], array_map(static fn ($e) => $e->id, $this->service->getPath($this->service->loadEntry($a1->id))));
        self::assertSame(3, $this->service->countAllEntries('tags'));
        self::assertSame([$b->id, $a->id], array_map(static fn ($e) => $e->id, $this->service->loadRoots('tags')));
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

    public function testAnEntryIsPutBeforeOrAfterASiblingAndChangesParentIfNeeded(): void
    {
        $a = $this->create('a', 'Alpha');
        $b = $this->create('b', 'Bravo');
        $c = $this->create('c', 'Charlie');
        $c1 = $this->create('c1', 'Child', $c->id);
        $order = fn (): array => array_map(static fn ($e) => $e->identifier, $this->service->loadRoots('tags'));

        $this->service->moveEntryRelativeToSibling($c, $a, TaxonomyServiceInterface::MOVE_POSITION_PREV);
        self::assertSame(['c', 'a', 'b'], $order());
        $this->service->moveEntryRelativeToSibling($c, $b, TaxonomyServiceInterface::MOVE_POSITION_NEXT);
        self::assertSame(['a', 'b', 'c'], $order());
        $this->service->moveEntryRelativeToSibling($a, $b, TaxonomyServiceInterface::MOVE_POSITION_NEXT);
        self::assertSame(['b', 'a', 'c'], $order());

        // From another level: the entry takes the parent of the sibling.
        $moved = $this->service->moveEntryRelativeToSibling($a, $c1, TaxonomyServiceInterface::MOVE_POSITION_PREV);
        self::assertSame($c->id, $moved->parentId);
        self::assertSame(['a', 'c1'], array_map(static fn ($e) => $e->identifier, $this->service->loadChildren($this->service->loadEntry($c->id))));
        self::assertSame(2, $this->service->countChildren($this->service->loadEntry($c->id)));
        self::assertSame(['c1'], array_map(static fn ($e) => $e->identifier, $this->service->loadChildren($this->service->loadEntry($c->id), false, 1, 5)));
    }

    public function testASiblingMoveRefusesNonsense(): void
    {
        $a = $this->create('a', 'Alpha');
        $a1 = $this->create('a1', 'Child', $a->id);
        $b = $this->create('b', 'Bravo');

        foreach ([
            fn () => $this->service->moveEntryRelativeToSibling($a, $a, 'next'),
            fn () => $this->service->moveEntryRelativeToSibling($a, $a1, 'next'),
            fn () => $this->service->moveEntryRelativeToSibling($a, $b, 'sideways'),
            fn () => $this->service->moveEntryRelativeToSibling($a, $this->create('x', 'X', null, 'categories'), 'next'),
        ] as $call) {
            try {
                $call();
                self::fail('expected InvalidTaxonomyEntry');
            } catch (InvalidTaxonomyEntry) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testUpdateChangesNamesAndKeepsTheOrder(): void
    {
        $a = $this->create('a', 'Alpha');
        $this->create('b', 'Bravo');

        $this->service->updateEntry($a, new TaxonomyEntryUpdateStruct(names: ['eng-GB' => 'Zulu', 'fre-FR' => 'Zoulou']));
        $all = $this->service->loadAllEntries('tags');
        self::assertSame(['a', 'b'], array_map(static fn ($e) => $e->identifier, $all), 'a rename does not move the entry: the order is manual');
        self::assertSame('Zoulou', $all[0]->getName('fre-FR'));
    }

    public function testDeleteTakesTheSubtreeAndTheAssignments(): void
    {
        $a = $this->create('a', 'Alpha');
        $a1 = $this->create('a1', 'Child', $a->id);
        $keep = $this->create('k', 'Keep');
        $this->assignments->assign(10, 1, 100, [$a->id, $a1->id, $keep->id]);

        self::assertSame(2, $this->service->deleteEntry($a));
        self::assertSame(1, $this->service->countAllEntries('tags'));
        self::assertSame(['delete '.$a->id], array_slice($this->tree->calls, -1));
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

    public function testAnEntryIsMadeChangedMovedAndDeletedThroughItsContent(): void
    {
        $climate = $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'climate', ['eng-GB' => 'Climate'], 'eng-GB', null, 'remote-climate', ['eng-GB' => 'About climate'], 55));
        self::assertSame('remote-climate', $climate->remoteId);
        self::assertSame($climate->id, $this->service->loadEntryByRemoteId('remote-climate')->id);
        self::assertSame(55, $climate->imageContentId);
        self::assertSame(['eng-GB' => 'About climate'], $climate->descriptions);

        $energy = $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'energy', ['eng-GB' => 'Energy'], 'eng-GB'));
        $renamed = $this->service->updateEntry($energy, new TaxonomyEntryUpdateStruct(null, ['eng-GB' => 'Energy', 'fre-FR' => 'Énergie']));
        self::assertSame('Énergie', $renamed->names['fre-FR']);

        $moved = $this->service->moveEntry($renamed, $climate);
        self::assertSame($climate->id, $moved->parentId);

        self::assertSame(2, $this->service->deleteEntry($climate), 'the entry and the one below it');
        self::assertSame(['create climate', 'create energy', 'update energy', 'move energy', 'delete '.$climate->id], $this->tree->calls);
        $this->expectException(TaxonomyEntryNotFound::class);
        $this->service->loadEntryByIdentifier('tags', 'energy');
    }

    public function testNothingIsWrittenWhenNothingChanges(): void
    {
        $a = $this->create('a', 'Alpha');
        $this->service->updateEntry($a, new TaxonomyEntryUpdateStruct('a'));

        self::assertSame(['create a'], $this->tree->calls);
    }

    public function testAParentOfAnotherTaxonomyIsRefused(): void
    {
        $topic = $this->create('topic', 'Topic', null, 'categories');
        $this->expectException(InvalidTaxonomyEntry::class);
        $this->create('child', 'Child', $topic->id);
    }

    public function testDeletingAnEntryLeavesNoAssignmentOfItsSubtree(): void
    {
        $a = $this->create('a', 'Alpha');
        $a1 = $this->create('a1', 'Child', $a->id);
        $this->assignments->assign(10, 1, 100, [$a1->id]);

        $this->service->deleteEntry($a);

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM masilia_taxonomy_assignments'));
    }
}
