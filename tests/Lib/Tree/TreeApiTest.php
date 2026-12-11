<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tree\TreeApi;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class TreeApiTest extends TestCase
{
    private TaxonomyService $service;

    private TreeApi $api;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $tree = new InMemoryTree();
        $configuration = ConfigurationFactory::tags();
        $this->service = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), $configuration, new EventDispatcher());

        // Content N has its main location N * 10.
        $content = $this->createStub(ContentService::class);
        $content->method('loadContentInfoList')->willReturnCallback(static fn (array $ids): array => array_map(static fn (int $id): ContentInfo => new ContentInfo(['id' => $id, 'mainLocationId' => $id * 10]), $ids));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $this->api = new TreeApi($this->service, $configuration, $content, $this->createStub(LocationService::class), $repository);
    }

    private function create(string $identifier, string $name, ?int $parent = null, string $language = 'eng-GB'): TaxonomyEntry
    {
        return $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', $identifier, [$language => $name], $language, $parent));
    }

    public function testTheRootAndTheChildrenAreNodesWithTheirLocationAndChildCount(): void
    {
        $trade = $this->create('trade', 'Trade');
        $this->create('export', 'Export', $trade->id);
        $this->create('import', 'Import', $trade->id);

        $root = $this->api->root('tags', null, false);
        self::assertCount(1, $root['nodes']);
        self::assertEquals(['id' => $trade->id, 'name' => 'Trade', 'childCount' => 2, 'locationId' => $trade->id * 10, 'hidden' => false], array_intersect_key($root['nodes'][0], array_flip(['id', 'name', 'childCount', 'locationId', 'hidden'])));

        $children = $this->api->children($trade, null, false, 1, 5);
        self::assertSame(2, $children['total']);
        self::assertSame(['import'], array_column($children['nodes'], 'identifier'));
    }

    public function testHiddenEntriesAreListedOnlyWhenAsked(): void
    {
        $trade = $this->create('trade', 'Trade');
        $secret = $this->create('secret', 'Secret', $trade->id);
        $tree = new ReflectionProperty($this->service, 'entries');
        $tree->getValue($this->service)->hide($secret->id);

        self::assertCount(0, $this->api->children($trade, null, false, 0, null)['nodes']);
        $shown = $this->api->children($trade, null, true, 0, null)['nodes'];
        self::assertCount(1, $shown);
        self::assertTrue($shown[0]['hidden']);
    }

    public function testTheNameFollowsTheLanguageAndFallsBackToTheMainOne(): void
    {
        $entry = $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'trade', ['eng-GB' => 'Trade', 'fre-FR' => 'Commerce'], 'eng-GB', null));

        self::assertSame('Commerce', $this->api->root('tags', 'fre-FR', false)['nodes'][0]['name']);
        self::assertSame('Trade', $this->api->root('tags', 'ger-DE', false)['nodes'][0]['name']);
        self::assertSame($entry->id, $this->api->root('tags', null, false)['nodes'][0]['id']);
    }

    public function testTheSubtreeGivesEveryLevelOnTheWayToTheEntries(): void
    {
        $a = $this->create('a', 'A');
        $b = $this->create('b', 'B', $a->id);
        $c = $this->create('c', 'C', $b->id);
        $this->create('d', 'D', $b->id);
        $this->create('z', 'Z');

        $levels = $this->api->subtree('tags', [$c->id], null, false);

        self::assertEqualsCanonicalizing(['root', (string) $a->id, (string) $b->id, (string) $c->id], array_keys($levels));
        self::assertSame(['a', 'z'], array_column($levels['root'], 'identifier'));
        self::assertSame(['c', 'd'], array_column($levels[(string) $b->id], 'identifier'));
    }

    public function testSearchFindsByNameInAnyLanguageOrIdentifierWithoutAccentsAndGivesThePath(): void
    {
        $trade = $this->create('trade', 'Trade');
        $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'resilience', ['eng-GB' => 'Resilience', 'fre-FR' => 'Résilience'], 'eng-GB', $trade->id));
        $this->create('solar', 'Solar');

        self::assertSame([], $this->api->search('tags', 'r', null, false), 'one letter is not a search');
        $byFrench = $this->api->search('tags', 'RESILIENCE', 'eng-GB', false);
        self::assertSame(['resilience'], array_column($byFrench, 'identifier'));
        self::assertSame(['Trade'], $byFrench[0]['path']);
        self::assertSame(['resilience'], array_column($this->api->search('tags', 'résil', null, false), 'identifier'));
        self::assertSame(['solar'], array_column($this->api->search('tags', 'sol', null, false), 'identifier'));
    }

    public function testMoveGoesUnderAParentOrNextToASiblingAndReportsWhatItRefused(): void
    {
        $a = $this->create('a', 'A');
        $b = $this->create('b', 'B');
        $c = $this->create('c', 'C', $a->id);

        $result = $this->api->move([$c->id, 9999], $b->id, null, null);
        self::assertSame([$c->id], $result['done']);
        self::assertArrayHasKey(9999, $result['skipped']);
        self::assertSame($b->id, $this->service->loadEntry($c->id)->parentId);

        self::assertSame([$b->id], $this->api->move([$b->id], null, null, null)['done'], 'to where it already is: nothing to do, not an error');
        $this->api->move([$b->id], null, $a->id, 'prev');
        self::assertSame(['b', 'a'], array_column($this->api->root('tags', null, false)['nodes'], 'identifier'));

        $intoItself = $this->api->move([$b->id], $c->id, null, null);
        self::assertSame([], $intoItself['done']);
        self::assertArrayHasKey($b->id, $intoItself['skipped']);
    }

    public function testDeleteLeavesAloneAnEntryWhoseSubtreeReachesTheLimitAndNeverDeletesTwice(): void
    {
        $big = $this->create('big', 'Big');
        foreach (['x', 'y'] as $child) {
            $this->create($child, $child, $big->id);
        }
        $small = $this->create('small', 'Small');
        $leaf = $this->create('leaf', 'Leaf', $small->id);

        $result = $this->api->delete([$big->id, $small->id, $leaf->id], 3);

        self::assertArrayHasKey($big->id, $result['skipped']);
        self::assertEqualsCanonicalizing([$small->id, $leaf->id], $result['done']);
        self::assertArrayNotHasKey($leaf->id, $result['skipped']);
        self::assertSame(['big'], array_column($this->api->root('tags', null, false)['nodes'], 'identifier'));
        self::assertSame(3, $this->service->countAllEntries('tags'));
    }
}
