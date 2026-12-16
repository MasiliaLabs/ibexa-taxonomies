<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\Bundle\IbexaTaxonomies\Controller\TaxonomyTreeApiController;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Suggestion\EntrySuggester;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use Masilia\IbexaTaxonomies\Tree\TreeApi;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** The site that the tree API is asked for: unknown or not readable is refused, and the levels opened are those of that site only. */
final class TaxonomyTreeApiControllerScopeTest extends TestCase
{
    private int $a;

    private int $b;

    /** @var list<string> the remote ids of the folders the tree asked for */
    private array $folders = [];

    /** @param list<string> $readable the sites the user may read */
    private function controller(array $readable): TaxonomyTreeApiController
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $configuration = ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]);
        $tree = new InMemoryTree();
        $service = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), $configuration, new EventDispatcher());
        $this->a = $service->createEntry(new TaxonomyEntryCreateStruct('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, null, [], null, 'site_a_group'))->id;
        $this->b = $service->createEntry(new TaxonomyEntryCreateStruct('tags', 'wind', ['eng-GB' => 'Wind'], 'eng-GB', null, null, [], null, 'site_b_group'))->id;

        $resolver = $this->createStub(PermissionResolver::class);
        $resolver->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $target): bool => ($target->scope ?? null) === null || \in_array($target->scope, $readable, true));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturnCallback(function (string $remoteId): Location {
            $this->folders[] = $remoteId;
            $location = $this->createStub(Location::class);
            $location->method('__get')->willReturn(1);

            return $location;
        });
        $treeApi = new TreeApi($service, $configuration, $this->createStub(ContentService::class), $locations, $repository);

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $container = new Container();
        $container->set('security.authorization_checker', $checker);
        $controller = new TaxonomyTreeApiController($treeApi, $service, $configuration, new TaxonomyAccess($resolver), $this->createStub(ConfigResolverInterface::class), (new ReflectionClass(EntrySuggester::class))->newInstanceWithoutConstructor());
        $controller->setContainer($container);

        return $controller;
    }

    public function testAnUnknownOrUnreadableSiteIsRefused(): void
    {
        $controller = $this->controller(['site_a_group']);
        foreach (['site_unknown', 'site_b_group'] as $scope) {
            try {
                $controller->subtree(Request::create('/', 'GET', ['scope' => $scope]), 'tags');
                self::fail('expected the site to be refused');
            } catch (AccessDeniedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheLevelsOfASubtreeAreThoseOfTheSiteAskedFor(): void
    {
        $controller = $this->controller(['site_a_group', 'site_b_group']);
        $request = Request::create('/', 'GET', ['scope' => 'site_a_group', 'ids' => [$this->a, $this->b]]);

        $levels = json_decode((string) $controller->subtree($request, 'tags')->getContent(), true, flags: \JSON_THROW_ON_ERROR)['levels'];

        self::assertSame(['Solar'], array_map(static fn (array $node): string => $node['name'], $levels['root']));
        self::assertArrayHasKey((string) $this->a, $levels);
        self::assertArrayNotHasKey((string) $this->b, $levels, 'the entry of the other site opens no level');
    }

    public function testTheEntriesOfASiteThatTheUserMayNotReadOpenNoLevel(): void
    {
        $controller = $this->controller(['site_a_group']);
        $levels = json_decode((string) $controller->subtree(Request::create('/', 'GET', ['ids' => [$this->a, $this->b]]), 'tags')->getContent(), true, flags: \JSON_THROW_ON_ERROR)['levels'];

        self::assertArrayHasKey((string) $this->a, $levels);
        self::assertArrayNotHasKey((string) $this->b, $levels);
    }

    public function testTheRootListsTheSitesTheUserMayReadAndTheFolderOfTheSiteAsked(): void
    {
        $controller = $this->controller(['site_b_group']);

        $all = json_decode((string) $controller->root(Request::create('/'), 'tags')->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([['scope' => 'site_b_group', 'label' => 'site_b_group']], $all['sites'], 'only the sites the user may read');

        $this->folders = [];
        $one = json_decode((string) $controller->root(Request::create('/', 'GET', ['scope' => 'site_b_group']), 'tags')->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['taxonomy_tags_site_b_group_folder'], $this->folders, 'a new entry is made in the folder of its site');
        self::assertNotNull($one['folder']);
    }
}
