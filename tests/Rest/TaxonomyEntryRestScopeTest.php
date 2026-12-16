<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Rest;

use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Rest\Input\Dispatcher as InputDispatcher;
use Masilia\Bundle\IbexaTaxonomies\Rest\Controller\TaxonomyEntryController;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Service\BulkAssigner;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use Masilia\IbexaTaxonomies\Tree\TreeApi;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;

/** An editor of one site, through the REST API: the entries of the other site are neither listed nor readable nor writable. */
final class TaxonomyEntryRestScopeTest extends TestCase
{
    private TaxonomyEntryController $controller;

    private int $a;

    private int $b;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $configuration = ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]);

        // The user holds the policy for the site A only (a check on the whole taxonomy passes, as for a role limited to some sites).
        $resolver = $this->createStub(PermissionResolver::class);
        $resolver->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $target): bool => ($target->scope ?? null) === null || $target->scope === 'site_a_group');
        $tree = new InMemoryTree();
        $seed = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), $configuration, new EventDispatcher());
        $service = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), $configuration, new EventDispatcher(), $resolver);
        $this->a = $seed->createEntry(new TaxonomyEntryCreateStruct('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, null, [], null, 'site_a_group'))->id;
        $this->b = $seed->createEntry(new TaxonomyEntryCreateStruct('tags', 'wind', ['eng-GB' => 'Wind'], 'eng-GB', null, null, [], null, 'site_b_group'))->id;

        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('hasAccess')->willReturn(true);
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturn(3);
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $content = $this->createStub(ContentService::class);
        $treeApi = new TreeApi($service, $configuration, $content, $this->createStub(LocationService::class), $repository);
        $assigner = new BulkAssigner($content, $this->createStub(ContentTypeService::class));
        $this->controller = new TaxonomyEntryController($service, $permissions, new TaxonomyAccess($resolver), $config, $treeApi, $assigner, $this->createStub(TaxonomyEntryAssignmentServiceInterface::class), $content);
        $this->controller->setInputDispatcher($this->createStub(InputDispatcher::class));
    }

    public function testTheListShowsTheEntriesOfTheSitesTheUserMayRead(): void
    {
        $list = $this->controller->list(Request::create('/'), 'tags');

        self::assertSame([$this->a], array_map(static fn ($entry): int => $entry->id, $list->entries));
    }

    public function testAnEntryOfAnotherSiteCannotBeReadWhateverTheWayIn(): void
    {
        self::assertSame('solar', $this->controller->load($this->a)->identifier);
        foreach ([
            fn () => $this->controller->load($this->b),
            fn () => $this->controller->children(Request::create('/'), $this->b),
            fn () => $this->controller->delete($this->b),
            fn () => $this->controller->loadByIdentifier('tags', 'wind'),
        ] as $call) {
            try {
                $call();
                self::fail('expected the entry of the other site to be refused');
            } catch (UnauthorizedException|NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheSameIdentifierInTwoSitesIsFoundByTheSiteAsked(): void
    {
        $tree = (new ReflectionProperty($this->controller, 'taxonomies'))->getValue($this->controller);
        $tree->createEntry(new TaxonomyEntryCreateStruct('tags', 'wind', ['eng-GB' => 'Wind A'], 'eng-GB', null, null, [], null, 'site_a_group'));

        self::assertSame('Wind A', $this->controller->loadByIdentifier('tags', 'wind', Request::create('/?scope=site_a_group'))->getName());
        $this->expectException(UnauthorizedException::class);
        $this->controller->loadByIdentifier('tags', 'wind', Request::create('/?scope=site_b_group'));
    }
}
