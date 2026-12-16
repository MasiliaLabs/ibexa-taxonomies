<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Security\Limitation\TaxonomyLimitationType;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** A taxonomy with entries per site: the scope of the siteaccess is the default, an entry stays in its scope. */
final class ScopedTaxonomyServiceTest extends TestCase
{
    private TaxonomyService $service;

    private InMemoryTree $tree;

    private Connection $connection;

    private TaxonomyConfiguration $configuration;

    /** The scope the "current siteaccess" is in (null: the shared admin). */
    private ?string $current = 'site_a_group';

    protected function setUp(): void
    {
        $this->connection = $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => [
            'tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']],
            'categories' => 'Categories',
        ]]]);
        $this->configuration = $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
        // The reader and the writer are one object: the same tree.
        $this->tree = $tree = new InMemoryTree();
        $this->service = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), $configuration, new EventDispatcher(), null, $this->resolver());
    }

    private function resolver(): ScopeResolverInterface
    {
        return new readonly class($this) implements ScopeResolverInterface {
            public function __construct(private ScopedTaxonomyServiceTest $test)
            {
            }

            public function currentScope(string $taxonomy): ?string
            {
                return $taxonomy === 'tags' ? $this->test->current() : null;
            }
        };
    }

    public function current(): ?string
    {
        return $this->current;
    }

    private function create(string $identifier, string $name, ?int $parent = null, ?string $scope = null, string $taxonomy = 'tags'): TaxonomyEntry
    {
        return $this->service->createEntry(new TaxonomyEntryCreateStruct($taxonomy, $identifier, ['eng-GB' => $name], 'eng-GB', $parent, null, [], null, $scope));
    }

    public function testANewEntryIsInTheScopeOfTheCurrentSiteAndItsChildrenInTheScopeOfTheirParent(): void
    {
        $a = $this->create('solar', 'Solar');
        $this->current = 'site_b_group';
        $child = $this->create('pv', 'PV', $a->id);

        self::assertSame('site_a_group', $a->scope);
        self::assertSame('site_a_group', $child->scope, 'the parent decides');
    }

    public function testTheSameIdentifierAndNameAreFreeInAnotherScopeButNotInTheSame(): void
    {
        $this->create('solar', 'Solar');
        $this->current = 'site_b_group';
        $other = $this->create('solar', 'Solar');

        self::assertSame('site_b_group', $other->scope);
        $this->expectException(InvalidTaxonomyEntry::class);
        $this->create('solar', 'Other name');
    }

    public function testTheListsAndTheLookupFollowTheCurrentScope(): void
    {
        $this->create('solar', 'Solar');
        $this->current = 'site_b_group';
        $this->create('solar', 'Solar B');
        $this->create('wind', 'Wind');

        self::assertSame(['solar', 'wind'], array_map(static fn (TaxonomyEntry $e): string => $e->identifier, $this->service->loadAllEntries('tags')));
        self::assertSame('Solar B', $this->service->loadEntryByIdentifier('tags', 'solar')->getName('eng-GB'));
        self::assertSame('Solar', $this->service->loadEntryByIdentifier('tags', 'solar', 'site_a_group')->getName('eng-GB'));
        self::assertSame(1, $this->service->countAllEntries('tags', false, 'site_a_group'));
        $this->current = null;
        self::assertSame(3, $this->service->countAllEntries('tags'), 'the shared admin sees every scope');
    }

    public function testAnEntryNeedsAScopeInAScopedTaxonomyAndNoneInAGlobalOne(): void
    {
        $this->current = null;
        try {
            $this->create('solar', 'Solar');
            self::fail('a scoped taxonomy needs to know the site');
        } catch (InvalidTaxonomyEntry) {
        }

        self::assertSame('site_b_group', $this->create('solar', 'Solar', null, 'site_b_group')->scope);
        self::assertNull($this->create('energy', 'Energy', null, null, 'categories')->scope);
        $this->expectException(InvalidTaxonomyEntry::class);
        $this->create('x', 'X', null, 'site_a_group', 'categories');
    }

    public function testAScopeThatIsNotOneOfTheTaxonomyIsRefused(): void
    {
        $this->expectException(InvalidTaxonomyEntry::class);
        $this->create('solar', 'Solar', null, 'regain_group');
    }

    public function testAnEntryCannotMoveToAnotherScope(): void
    {
        $a = $this->create('solar', 'Solar');
        $b = $this->create('wind', 'Wind', null, 'site_b_group');

        $this->expectException(InvalidTaxonomyEntry::class);
        $this->service->moveEntry($a, $b);
    }

    public function testAnEntryCannotBeOrderedNextToAnEntryOfAnotherScope(): void
    {
        $a = $this->create('solar', 'Solar');
        $b = $this->create('wind', 'Wind', null, 'site_b_group');

        $this->expectException(InvalidTaxonomyEntry::class);
        $this->service->moveEntryRelativeToSibling($a, $b, TaxonomyService::MOVE_POSITION_PREV);
    }

    /** A user who holds the read policy only for the sites in $readable (and nothing in manage). */
    private function serviceOf(array $readable): TaxonomyService
    {
        $type = new TaxonomyLimitationType($this->configuration);
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $object): bool => $function === 'read'
            && $type->evaluate($type->buildValue($readable), new \Ibexa\Core\Repository\Values\User\UserReference(14), $object) === \Ibexa\Contracts\Core\Limitation\Type::ACCESS_GRANTED);

        return new TaxonomyService($this->tree, $this->tree, new AssignmentGateway($this->connection), $this->configuration, new EventDispatcher(), $permissions, $this->resolver());
    }

    public function testTheSharedAdminListsOnlyTheSitesTheUserMayRead(): void
    {
        $this->create('solar', 'Solar');
        $this->current = 'site_b_group';
        $this->create('wind', 'Wind');
        $this->current = null;

        self::assertSame(['solar'], array_map(static fn (TaxonomyEntry $e): string => $e->identifier, $this->serviceOf(['tags:site_a_group'])->loadAllEntries('tags')));
        self::assertSame(1, $this->serviceOf(['tags:site_a_group'])->countAllEntries('tags'));
        self::assertSame(['solar'], array_map(static fn (TaxonomyEntry $e): string => $e->identifier, $this->serviceOf(['tags:site_a_group'])->loadRoots('tags')));
        self::assertSame(2, $this->serviceOf(['tags'])->countAllEntries('tags'), 'a role of the whole taxonomy reads every site');
        self::assertSame(2, $this->service->countAllEntries('tags'), 'a service with no user is not limited');
    }

    public function testAnEntryOfNoSiteIsReadOnlyByARoleOfTheWholeTaxonomy(): void
    {
        $this->tree->create('tags', 'old', ['eng-GB' => 'Old'], 'eng-GB', null, [], null, null);

        $this->current = null;

        self::assertSame(['old'], array_map(static fn (TaxonomyEntry $e): string => $e->identifier, $this->serviceOf(['tags'])->loadAllEntries('tags')));
        self::assertSame([], $this->serviceOf(['tags:site_a_group'])->loadAllEntries('tags'));
    }

    /** A user who holds the read and manage policies for the values given (`tags:site_a_group`...). */
    private function managerOf(array $values): TaxonomyService
    {
        $type = new TaxonomyLimitationType($this->configuration);
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $object): bool => \in_array($function, ['read', 'manage'], true)
            && $type->evaluate($type->buildValue($values), new \Ibexa\Core\Repository\Values\User\UserReference(14), $object) === \Ibexa\Contracts\Core\Limitation\Type::ACCESS_GRANTED);

        return new TaxonomyService($this->tree, $this->tree, new AssignmentGateway($this->connection), $this->configuration, new EventDispatcher(), $permissions, $this->resolver());
    }

    public function testInTheAdminTheSiteOfANewEntryIsTheOnlySiteTheUserMayManage(): void
    {
        $this->current = null;
        $service = $this->managerOf(['tags:site_b_group']);

        $new = $service->createEntry(new TaxonomyEntryCreateStruct('tags', 'wind', ['eng-GB' => 'Wind'], 'eng-GB', null, null, [], null, null));

        self::assertSame('site_b_group', $new->scope);
    }

    public function testInTheAdminAUserOfSeveralSitesHasToSayWhichOne(): void
    {
        $this->current = null;
        $service = $this->managerOf(['tags']);

        $this->expectException(InvalidTaxonomyEntry::class);
        $service->createEntry(new TaxonomyEntryCreateStruct('tags', 'wind', ['eng-GB' => 'Wind'], 'eng-GB', null, null, [], null, null));
    }

    public function testInTheAdminAnIdentifierOfSeveralSitesIsTheOneOfASiteTheUserMayRead(): void
    {
        $this->create('wind', 'Wind A');
        $this->current = 'site_b_group';
        $this->create('wind', 'Wind B');
        $this->current = null;

        self::assertSame('site_b_group', $this->serviceOf(['tags:site_b_group'])->loadEntryByIdentifier('tags', 'wind')->scope);
        self::assertSame('site_a_group', $this->serviceOf(['tags:site_a_group'])->loadEntryByIdentifier('tags', 'wind')->scope);
        self::assertSame('site_b_group', $this->serviceOf(['tags:site_b_group'])->loadEntryByIdentifier('tags', 'wind', 'site_b_group')->scope);
    }
}
