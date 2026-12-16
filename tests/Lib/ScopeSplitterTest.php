<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use InvalidArgumentException;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Setup\ScopeSplitter;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The tree that was global: energy > solar, and wind. Content 1 and 3 are in site A, content 2 in site B, content 9 in no site.
 *   content 1: solar            content 2: solar, wind          content 3: wind          content 9: energy
 */
final class ScopeSplitterTest extends TestCase
{
    private Connection $connection;

    private InMemoryTree $tree;

    private ScopeSplitter $splitter;

    /** @var array<int, ?string> */
    private array $sites = [1 => 'site_a_group', 2 => 'site_b_group', 3 => 'site_a_group', 9 => null];

    private int $energy;

    private int $solar;

    private int $wind;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE ibexa_content (id INTEGER PRIMARY KEY, current_version INT NOT NULL)');
        foreach ([1 => 2, 2 => 1, 3 => 1, 9 => 1, 50 => 1] as $id => $version) {
            $this->connection->insert('ibexa_content', ['id' => $id, 'current_version' => $version]);
        }
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']], 'categories' => 'Categories']]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
        $this->tree = new InMemoryTree();
        $gateway = new AssignmentGateway($this->connection);
        $service = new TaxonomyService($this->tree, $this->tree, $gateway, $configuration, new EventDispatcher());
        $this->splitter = new ScopeSplitter($this->tree, $service, $gateway, $configuration);

        $this->energy = $this->tree->create('tags', 'energy', ['eng-GB' => 'Energy'], 'eng-GB', null, ['eng-GB' => 'All energy'], null, null);
        $this->solar = $this->tree->create('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', $this->energy, [], 55, null);
        $this->wind = $this->tree->create('tags', 'wind', ['eng-GB' => 'Wind'], 'eng-GB', null, [], null, null);
        foreach ([[1, $this->solar], [2, $this->solar], [2, $this->wind], [3, $this->wind], [9, $this->energy]] as [$content, $entry]) {
            // two versions of the content 1 use the entry: the history is repointed too
            foreach ($content === 1 ? [1, 2] : [1] as $version) {
                $this->connection->insert('masilia_taxonomy_assignments', ['entry_id' => $entry, 'content_id' => $content, 'version_no' => $version, 'field_id' => 100 + $content]);
            }
        }
    }

    /** @return list<int> */
    private function entriesOf(int $content, int $version = 1): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT entry_id FROM masilia_taxonomy_assignments WHERE content_id = :c AND version_no = :v ORDER BY entry_id', ['c' => $content, 'v' => $version]));
    }

    private function split(bool $dryRun = false): array
    {
        return $this->splitter->split('tags', fn (int $content): ?string => $this->sites[$content], $dryRun);
    }

    /** @return list<string> */
    private function identifiers(string $scope): array
    {
        return array_map(static fn (TaxonomyEntry $e): string => $e->identifier, $this->tree->all('tags', true, $scope));
    }

    public function testEachSiteGetsTheEntriesItsContentsUseWithTheirParents(): void
    {
        $report = $this->split();

        self::assertSame(['energy', 'solar', 'wind'], $this->identifiers('site_a_group'));
        self::assertSame(['energy', 'solar', 'wind'], $this->identifiers('site_b_group'));
        self::assertSame(3, $report['created']['site_a_group']);
        self::assertSame(3, $report['created']['site_b_group']);

        $copy = $this->tree->findInScope('tags', 'solar', 'site_a_group');
        self::assertNotNull($copy);
        self::assertSame($this->tree->findInScope('tags', 'energy', 'site_a_group')?->id, $copy->parentId);
        self::assertSame(55, $copy->imageContentId);
        self::assertSame('Solar', $copy->getName('eng-GB'));
        self::assertSame('All energy', $this->tree->findInScope('tags', 'energy', 'site_a_group')?->descriptions['eng-GB'] ?? null);
    }

    public function testTheContentsUseTheCopyOfTheirSiteInEveryVersion(): void
    {
        $this->split();

        $solarA = $this->tree->findInScope('tags', 'solar', 'site_a_group')?->id;
        $solarB = $this->tree->findInScope('tags', 'solar', 'site_b_group')?->id;
        self::assertSame([$solarA], $this->entriesOf(1, 1));
        self::assertSame([$solarA], $this->entriesOf(1, 2));
        self::assertContains($solarB, $this->entriesOf(2));
        self::assertNotContains($this->solar, $this->entriesOf(2));
        self::assertSame([$this->energy], $this->entriesOf(9), 'a content in no site keeps the entry it had');
    }

    public function testAContentInNoSiteIsReportedAndTheOriginalsStay(): void
    {
        $report = $this->split();

        self::assertSame([$this->energy => [9]], $report['unplaced']);
        self::assertNotNull($this->tree->find($this->solar));
        self::assertNull($this->tree->find($this->solar)?->scope);
    }

    public function testARowOfAnOldVersionOfAContentInNoSiteIsNotReported(): void
    {
        // content 50 is in no site and only an old version of it used the entry (the field it was in was removed since)
        $this->connection->insert('masilia_taxonomy_assignments', ['entry_id' => $this->wind, 'content_id' => 50, 'version_no' => 0, 'field_id' => 150]);
        $this->sites[50] = null;

        self::assertSame([$this->energy => [9]], $this->split()['unplaced']);
        $this->splitter->purge('tags', false);
        self::assertNull($this->tree->find($this->wind), 'what only an old version used is not kept');
    }

    public function testRunningItAgainFindsWhatWasMade(): void
    {
        $this->split();
        $again = $this->split();

        self::assertSame(0, $again['created']['site_a_group']);
        self::assertSame(0, $again['created']['site_b_group']);
        self::assertCount(3, $this->tree->all('tags', true, 'site_a_group'));
    }

    public function testADryRunChangesNothing(): void
    {
        $report = $this->split(true);

        self::assertSame(3, $report['created']['site_a_group']);
        self::assertSame([], $this->identifiers('site_a_group'));
        self::assertSame([$this->solar], $this->entriesOf(1));
    }

    public function testTheContentsRepointedAreHandedToTheCaller(): void
    {
        $handed = [];
        $this->splitter->split('tags', fn (int $content): ?string => $this->sites[$content], false, function (array $ids) use (&$handed): void {
            $handed = $ids;
        });

        sort($handed);
        self::assertSame([1, 2, 3], $handed);
    }

    public function testPurgeDeletesWhatNothingUsesAndKeepsWhatAContentInNoSiteStillUses(): void
    {
        $this->split();

        $first = $this->splitter->purge('tags', true);
        self::assertSame([$this->wind], $first['deleted'], 'the dry run only says');
        self::assertArrayHasKey($this->energy, $first['kept']);
        self::assertNotNull($this->tree->find($this->wind));

        $this->splitter->purge('tags', false);
        self::assertNull($this->tree->find($this->wind));
        self::assertNotNull($this->tree->find($this->energy), 'still used by the content in no site');
        self::assertNotNull($this->tree->find($this->solar));
        self::assertCount(3, $this->tree->all('tags', true, 'site_a_group'), 'the copies are not touched');
    }

    public function testATaxonomyWithoutScopesIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->splitter->split('categories', static fn (int $id): ?string => null, false);
    }
}
