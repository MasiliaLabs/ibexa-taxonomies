<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tree\TreeApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** The tree of the admin follows the site that is asked for. */
final class TreeApiScopeTest extends TestCase
{
    private TreeApi $api;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $tree = new InMemoryTree();
        $configuration = ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]);
        $service = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), $configuration, new EventDispatcher());
        foreach ([['solar', 'site_a_group'], ['wind', 'site_b_group'], ['hydro', 'site_a_group']] as [$identifier, $scope]) {
            $service->createEntry(new TaxonomyEntryCreateStruct('tags', $identifier, ['eng-GB' => ucfirst($identifier)], 'eng-GB', null, null, [], null, $scope));
        }
        $content = $this->createStub(ContentService::class);
        $content->method('loadContentInfoList')->willReturn([]);
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $this->api = new TreeApi($service, $configuration, $content, $this->createStub(LocationService::class), $repository);
    }

    /** @param array<int, array<string, mixed>> $nodes @return list<string> */
    private function names(array $nodes): array
    {
        return array_map(static fn (array $node): string => (string) $node['name'], $nodes);
    }

    public function testTheRootAndTheSearchListTheEntriesOfTheSiteAskedFor(): void
    {
        self::assertSame(['Solar', 'Hydro'], $this->names($this->api->root('tags', null, false, 'site_a_group')['nodes']));
        self::assertSame(['Wind'], $this->names($this->api->root('tags', null, false, 'site_b_group')['nodes']));
        self::assertSame(['Wind'], $this->names($this->api->search('tags', 'wi', null, false, 'site_b_group')));
        self::assertSame([], $this->api->search('tags', 'wi', null, false, 'site_a_group'));
        self::assertSame(['Solar', 'Hydro'], $this->names($this->api->subtree('tags', [], null, false, 'site_a_group')['root']));
    }
}
