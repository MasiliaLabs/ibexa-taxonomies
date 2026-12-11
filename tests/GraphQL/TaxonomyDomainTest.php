<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\GraphQL;

use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\GraphQL\Schema\Builder;
use Ibexa\GraphQL\Schema\Builder\Input\Field;
use Masilia\Bundle\IbexaTaxonomies\GraphQL\EntryResolver;
use Masilia\Bundle\IbexaTaxonomies\GraphQL\TaxonomyDomain;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class TaxonomyDomainTest extends TestCase
{
    private TaxonomyService $service;

    private InMemoryTree $tree;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->tree = new InMemoryTree();
        $this->service = new TaxonomyService($this->tree, $this->tree, new AssignmentGateway($connection), ConfigurationFactory::with(['tags' => 'Tags', 'my_cats' => 'Cats']), new EventDispatcher());
    }

    private function resolver(bool $granted = true): EntryResolver
    {
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('canUser')->willReturn($granted);

        return new EntryResolver($this->service, $this->createStub(ContentService::class), ConfigurationFactory::with(['tags' => 'Tags', 'my_cats' => 'Cats']), new TaxonomyAccess($permissions));
    }

    private function entry(string $identifier, ?int $parent = null, string $taxonomy = 'tags'): int
    {
        return $this->service->createEntry(new TaxonomyEntryCreateStruct($taxonomy, $identifier, ['eng-GB' => ucfirst($identifier)], 'eng-GB', $parent))->id;
    }

    public function testEachTaxonomyIsAnItemOfTheDomainAndAFieldOfIt(): void
    {
        $domain = new TaxonomyDomain(ConfigurationFactory::with(['tags' => 'Tags', 'my_cats' => 'Cats']));
        self::assertSame([['MasiliaTaxonomy' => ['name' => 'tags']], ['MasiliaTaxonomy' => ['name' => 'my_cats']]], iterator_to_array($domain->iterate(), false));

        $schema = $this->createMock(Builder::class);
        $schema->method('hasTypeWithField')->willReturn(false);
        $added = [];
        $schema->expects(self::once())->method('addFieldToType')->willReturnCallback(static function (string $type, Field $field) use (&$added): void {
            $added = [$type, $field];
        });

        self::assertTrue($domain->canWork($schema, ['MasiliaTaxonomy' => ['name' => 'my_cats']]));
        $domain->work($schema, ['MasiliaTaxonomy' => ['name' => 'my_cats']]);
        self::assertSame('Domain', $added[0]);
        self::assertSame('my_cats', $added[1]->name);
        self::assertSame('MasiliaTaxonomy', $added[1]->type);
        self::assertStringContainsString('"my_cats"', $added[1]->resolve);
    }

    public function testAClashingOrInvalidNameIsLeftOut(): void
    {
        $domain = new TaxonomyDomain(ConfigurationFactory::tags());
        $taken = $this->createStub(Builder::class);
        $taken->method('hasTypeWithField')->willReturn(true);
        $free = $this->createStub(Builder::class);
        $free->method('hasTypeWithField')->willReturn(false);

        self::assertFalse($domain->canWork($taken, ['MasiliaTaxonomy' => ['name' => 'tags']]));
        self::assertFalse($domain->canWork($free, ['MasiliaTaxonomy' => ['name' => '9lives']]));
        self::assertFalse($domain->canWork($free, ['Other' => []]));
    }

    public function testATaxonomyIsResolvedOnlyWhenItExistsAndTheUserMayReadIt(): void
    {
        self::assertSame(['name' => 'tags', 'label' => 'Tags'], $this->resolver()->resolveTaxonomy('tags'));
        self::assertNull($this->resolver()->resolveTaxonomy('nope'));
        self::assertNull($this->resolver(granted: false)->resolveTaxonomy('tags'));
    }

    public function testAnEntryIsFoundByIdOrIdentifierInItsOwnTaxonomyOnly(): void
    {
        $solar = $this->entry('solar');
        $cat = $this->entry('news', null, 'my_cats');
        $resolver = $this->resolver();
        $tags = ['name' => 'tags', 'label' => 'Tags'];

        self::assertSame($solar, $resolver->resolveEntry($tags, $solar, null)?->id);
        self::assertSame($solar, $resolver->resolveEntry($tags, null, 'solar')?->id);
        self::assertNull($resolver->resolveEntry($tags, $cat, null), 'an entry of another taxonomy');
        self::assertNull($resolver->resolveEntry($tags, null, 'missing'));
        self::assertNull($resolver->resolveEntry($tags, 9999, null));
        self::assertNull($resolver->resolveEntry($tags, null, null));
    }

    public function testAHiddenEntryShowsOnlyToWhoManagesTheTaxonomy(): void
    {
        $solar = $this->entry('solar');
        $this->tree->hide($solar);
        $tags = ['name' => 'tags', 'label' => 'Tags'];

        self::assertSame($solar, $this->resolver()->resolveEntry($tags, $solar, null)?->id, 'the manager sees it');
        self::assertCount(1, $this->resolver()->resolveList($tags, false, 0, 10));
        self::assertSame(1, $this->resolver()->resolveCount($tags));
        self::assertNull($this->resolver(granted: false)->resolveEntry($tags, $solar, null));
        self::assertSame([], $this->resolver(granted: false)->resolveList($tags, false, 0, 10));
    }

    public function testTheListsAreRootsOrEverythingAndTheLimitIsClamped(): void
    {
        $parent = $this->entry('energy');
        $this->entry('solar', $parent);
        $this->entry('wind', $parent);
        $tags = ['name' => 'tags', 'label' => 'Tags'];
        $resolver = $this->resolver();

        self::assertCount(1, $resolver->resolveList($tags, true, 0, 10));
        self::assertCount(3, $resolver->resolveList($tags, false, 0, 10));
        self::assertCount(2, $resolver->resolveList($tags, false, 1, 10));
        self::assertCount(1, $resolver->resolveList($tags, false, 0, 0), 'a limit under 1 is 1');
        self::assertCount(3, $resolver->resolveList($tags, null, null, null), 'the defaults');
    }
}
