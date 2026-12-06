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

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_entries (id INTEGER PRIMARY KEY AUTOINCREMENT, taxonomy VARCHAR(100) NOT NULL, identifier VARCHAR(190) NOT NULL, parent_id INT DEFAULT NULL, lft INT NOT NULL DEFAULT 0, rgt INT NOT NULL DEFAULT 0, level INT NOT NULL DEFAULT 1, main_language VARCHAR(20) NOT NULL, names TEXT NOT NULL, icon VARCHAR(80) DEFAULT NULL, color VARCHAR(20) DEFAULT NULL, remote_id VARCHAR(100) DEFAULT NULL)');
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
        };

        $entries = new EntryGateway($this->connection);
        $assignments = new AssignmentGateway($this->connection);
        $this->service = new TaxonomyService($entries, $assignments, $configuration, new EventDispatcher());
        $this->assignments = new TaxonomyEntryAssignmentService($assignments, $entries);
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

    private function serviceWith(?\Ibexa\Contracts\Core\Repository\PermissionResolver $permissions, ?\Symfony\Contracts\Cache\TagAwareCacheInterface $cache): TaxonomyService
    {
        $configuration = (new \ReflectionProperty($this->service, 'configuration'))->getValue($this->service);

        return new TaxonomyService(new EntryGateway($this->connection), new AssignmentGateway($this->connection), $configuration, new EventDispatcher(), $permissions, $cache);
    }

    public function testChangesNeedTheManagePermission(): void
    {
        $permissions = $this->createStub(\Ibexa\Contracts\Core\Repository\PermissionResolver::class);
        $permissions->method('hasAccess')->willReturn(false);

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
}
