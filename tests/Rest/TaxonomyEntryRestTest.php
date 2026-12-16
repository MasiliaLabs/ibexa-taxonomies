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
use Ibexa\Contracts\Rest\Exceptions\Parser as ParserException;
use Ibexa\Contracts\Rest\Input\ParsingDispatcher;
use Ibexa\Core\Base\Exceptions\BadStateException;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Rest\Input\Dispatcher as InputDispatcher;
use Masilia\Bundle\IbexaTaxonomies\Rest\Controller\TaxonomyEntryController;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Rest\Parser\TaxonomyEntryBulkMoveParser;
use Masilia\IbexaTaxonomies\Rest\Parser\TaxonomyEntryContentsParser;
use Masilia\IbexaTaxonomies\Rest\Parser\TaxonomyEntryCreateParser;
use Masilia\IbexaTaxonomies\Rest\Parser\TaxonomyEntryMoveParser;
use Masilia\IbexaTaxonomies\Rest\Parser\TaxonomyEntryUpdateParser;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Service\BulkAssigner;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use Masilia\IbexaTaxonomies\Tree\TreeApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;

final class TaxonomyEntryRestTest extends TestCase
{
    private TaxonomyService $service;

    private ConfigResolverInterface $config;

    private TaxonomyConfiguration $taxonomies;

    /** @var list<string> the taxonomies the limitation of the user leaves out */
    private array $forbidden = [];

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->config = $this->createStub(ConfigResolverInterface::class);
        $this->config->method('getParameter')->willReturn(3);
        $this->taxonomies = ConfigurationFactory::with(['tags' => 'Tags', 'categories' => 'Categories']);
        $tree = new InMemoryTree();
        $this->service = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), $this->taxonomies, new EventDispatcher());
    }

    /** @param mixed $parsed what the body parser returns */
    private function controller(bool $granted = true, mixed $parsed = null): TaxonomyEntryController
    {
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('hasAccess')->willReturn($granted);
        $input = $this->createStub(InputDispatcher::class);
        $input->method('parse')->willReturn($parsed);
        $resolver = $this->createStub(PermissionResolver::class);
        $resolver->method('canUser')->willReturnCallback(fn (string $module, string $function, object $object): bool => $granted && !\in_array($object->taxonomy ?? '', $this->forbidden, true));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $content = $this->createStub(ContentService::class);
        $tree = new TreeApi($this->service, $this->taxonomies, $content, $this->createStub(LocationService::class), $repository);
        $assigner = new BulkAssigner($content, $this->createStub(ContentTypeService::class));
        $controller = new TaxonomyEntryController($this->service, $permissions, new TaxonomyAccess($resolver), $this->config, $tree, $assigner, $this->createStub(TaxonomyEntryAssignmentServiceInterface::class), $content);
        $controller->setInputDispatcher($input);

        return $controller;
    }

    private function body(string $json = '{}'): Request
    {
        return Request::create('/api/ibexa/v2/taxonomy/tags/entries', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $json);
    }

    public function testCreateLoadListMoveAndDelete(): void
    {
        $struct = new TaxonomyEntryCreateStruct('', 'solar', ['eng-GB' => 'Solar'], 'eng-GB');
        $created = $this->controller(parsed: $struct)->create($this->body(), 'tags')->entry;
        self::assertSame('tags', $created->taxonomy);

        $parent = $this->controller(parsed: new TaxonomyEntryCreateStruct('', 'energy', ['eng-GB' => 'Energy'], 'eng-GB'))->create($this->body(), 'tags')->entry;

        $reader = $this->controller();
        self::assertSame('solar', $reader->load($created->id)->identifier);
        self::assertSame($created->id, $reader->loadByIdentifier('tags', 'solar')->id);
        self::assertCount(2, $reader->list(Request::create('/'), 'tags')->entries);

        $moved = $this->controller(parsed: ['parentId' => $parent->id])->move($this->body('{"parentId": '.$parent->id.'}'), $created->id);
        self::assertSame($parent->id, $moved->parentId);

        $this->controller()->delete($created->id);
        $this->expectException(NotFoundException::class);
        $reader->load($created->id);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testUnknownTaxonomyAndEntryAreNotFound(): void
    {
        foreach ([fn () => $this->controller()->list(Request::create('/'), 'nope'), fn () => $this->controller()->load(999), fn () => $this->controller()->loadByIdentifier('tags', 'missing')] as $call) {
            try {
                $call();
                self::fail('expected NotFoundException');
            } catch (NotFoundException) {
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testWithoutThePolicyEveryCallIsRefused(): void
    {
        $denied = $this->controller(granted: false);
        foreach ([fn () => $denied->list(Request::create('/'), 'tags'), fn () => $denied->load(1), fn () => $denied->create($this->body(), 'tags'), fn () => $denied->move($this->body(), 1), fn () => $denied->delete(1)] as $call) {
            try {
                $call();
                self::fail('expected UnauthorizedException');
            } catch (UnauthorizedException) {
            }
        }
    }

    public function testTheTaxonomyLimitationIsAppliedToReadsAndWrites(): void
    {
        $struct = new TaxonomyEntryCreateStruct('', 'solar', ['eng-GB' => 'Solar'], 'eng-GB');
        $id = $this->controller(parsed: $struct)->create($this->body(), 'tags')->entry->id;

        // The user's policies reach "categories" only: the module is allowed, the taxonomy "tags" is not.
        $this->forbidden = ['tags'];
        $limited = $this->controller(parsed: $struct);
        foreach ([fn () => $limited->list(Request::create('/'), 'tags'), fn () => $limited->load($id), fn () => $limited->loadByIdentifier('tags', 'solar'), fn () => $limited->create($this->body(), 'tags'), fn () => $limited->move($this->body(), $id), fn () => $limited->delete($id)] as $call) {
            try {
                $call();
                self::fail('expected UnauthorizedException');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame($id, $this->service->loadEntry($id)->id, 'nothing was done');
    }

    public function testABigSubtreeIsNotDeletedAtOnce(): void
    {
        $controller = $this->controller();
        $parent = $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'big', ['eng-GB' => 'Big'], 'eng-GB'));
        $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'kid-1', ['eng-GB' => 'Kid 1'], 'eng-GB', $parent->id));
        // The limit is 3 here: the entry and one child are fine, with two children it is too much.
        $controller->delete($this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'small', ['eng-GB' => 'Small'], 'eng-GB'))->id);
        $this->service->createEntry(new TaxonomyEntryCreateStruct('tags', 'kid-2', ['eng-GB' => 'Kid 2'], 'eng-GB', $parent->id));

        $this->expectException(BadStateException::class);
        $controller->delete($parent->id);
    }

    public function testACreateBodyThatIsNotAnEntryIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->controller(parsed: ['wrong' => true])->create($this->body(), 'tags');
    }

    private function entry(string $identifier, ?int $parent = null, string $taxonomy = 'tags'): int
    {
        return $this->service->createEntry(new TaxonomyEntryCreateStruct($taxonomy, $identifier, ['eng-GB' => ucfirst($identifier)], 'eng-GB', $parent))->id;
    }

    public function testAnEntryIsChangedByPatch(): void
    {
        $id = $this->entry('solar');
        $updated = $this->controller(parsed: new TaxonomyEntryUpdateStruct('sun', ['eng-GB' => 'Sun']))->update($this->body(), $id);

        self::assertSame('sun', $updated->identifier);
        self::assertSame('Sun', $updated->getName('eng-GB'));
    }

    public function testAnUpdateBodyThatIsNotAnUpdateIsRefused(): void
    {
        $id = $this->entry('solar');
        $this->expectException(InvalidArgumentException::class);
        $this->controller(parsed: ['wrong' => true])->update($this->body(), $id);
    }

    public function testListsAndChildrenArePaged(): void
    {
        $parent = $this->entry('energy');
        foreach (['a', 'b', 'c'] as $kid) {
            $this->entry($kid, $parent);
        }
        $reader = $this->controller();

        $page = $reader->children(Request::create('/', 'GET', ['offset' => 1, 'limit' => 1]), $parent);
        self::assertCount(1, $page->entries);
        self::assertSame(3, $page->total);
        self::assertSame('masilia.rest.taxonomies.children', $page->route);

        $all = $reader->list(Request::create('/', 'GET', ['limit' => 2]), 'tags');
        self::assertCount(2, $all->entries);
        self::assertSame(4, $all->total);
        self::assertCount(4, $reader->list(Request::create('/'), 'tags')->entries, 'no limit: all of them');
    }

    public function testAContentIdIsAnEntryId(): void
    {
        $id = $this->entry('solar');

        self::assertSame('solar', $this->controller()->loadByContentId($id)->identifier);
        $this->expectException(NotFoundException::class);
        $this->controller()->loadByContentId(9999);
    }

    public function testSeveralEntriesAreDeletedAtOnceAndTheOthersAreListedWithTheReason(): void
    {
        $one = $this->entry('one');
        $two = $this->entry('two');
        $other = $this->entry('cat', null, 'categories');

        $result = $this->controller()->bulkDelete(Request::create("/?ids=$one,$two,$other,9999", 'DELETE'), 'tags');

        self::assertEqualsCanonicalizing([$one, $two], $result->done);
        self::assertArrayHasKey($other, $result->skipped, 'an entry of another taxonomy is not touched');
        self::assertArrayHasKey(9999, $result->skipped);
        self::assertSame($other, $this->service->loadEntry($other)->id);
    }

    public function testADeleteWithoutIdsIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->controller()->bulkDelete(Request::create('/', 'DELETE'), 'tags');
    }

    public function testSeveralEntriesAreMovedUnderAParentOrNextToASibling(): void
    {
        $parent = $this->entry('energy');
        $a = $this->entry('a');
        $b = $this->entry('b');
        $c = $this->entry('c');

        $under = $this->controller(parsed: ['ids' => [$a, $b], 'parentId' => $parent, 'siblingId' => null, 'position' => null])->bulkMove($this->body(), 'tags');
        self::assertSame([$a, $b], $under->done);
        self::assertSame($parent, $this->service->loadEntry($b)->parentId);

        $next = $this->controller(parsed: ['ids' => [$c], 'parentId' => null, 'siblingId' => $a, 'position' => 'prev'])->bulkMove($this->body(), 'tags');
        self::assertSame([$c], $next->done);
        self::assertSame($parent, $this->service->loadEntry($c)->parentId, 'next to a sibling means under its parent');
    }

    public function testABulkMoveOfAnotherTaxonomyIsSkipped(): void
    {
        $foreign = $this->entry('cat', null, 'categories');
        $result = $this->controller(parsed: ['ids' => [$foreign], 'parentId' => null, 'siblingId' => null, 'position' => null])->bulkMove($this->body(), 'tags');

        self::assertSame([], $result->done);
        self::assertArrayHasKey($foreign, $result->skipped);
    }

    public function testAssigningNeedsThePolicyAndABody(): void
    {
        $id = $this->entry('solar');
        $denied = $this->controller(granted: false);
        try {
            $denied->assignToContent($this->body(), $id);
            self::fail('expected UnauthorizedException');
        } catch (UnauthorizedException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        $this->controller(parsed: [])->unassignFromContent($this->body(), $id);
    }

    public function testTheNewParsersReadTheirBodies(): void
    {
        $dispatcher = $this->createStub(ParsingDispatcher::class);

        $update = (new TaxonomyEntryUpdateParser())->parse(['names' => ['eng-GB' => 'Sun'], 'imageContentId' => '0'], $dispatcher);
        self::assertNull($update->identifier);
        self::assertSame(['eng-GB' => 'Sun'], $update->names);
        self::assertSame(0, $update->imageContentId);

        $move = (new TaxonomyEntryBulkMoveParser())->parse(['ids' => ['3', 4], 'siblingId' => '7', 'position' => 'prev'], $dispatcher);
        self::assertSame([3, 4], $move['ids']);
        self::assertSame(7, $move['siblingId']);
        self::assertSame('prev', $move['position']);

        self::assertSame([12, 13], (new TaxonomyEntryContentsParser())->parse(['contentIds' => [12, '13', 12, 0]], $dispatcher));
    }

    public function testTheNewParsersRefuseABadBody(): void
    {
        $dispatcher = $this->createStub(ParsingDispatcher::class);
        foreach ([
            fn () => (new TaxonomyEntryBulkMoveParser())->parse(['ids' => []], $dispatcher),
            fn () => (new TaxonomyEntryBulkMoveParser())->parse(['ids' => [1], 'siblingId' => 2], $dispatcher),
            fn () => (new TaxonomyEntryContentsParser())->parse([], $dispatcher),
            fn () => (new TaxonomyEntryUpdateParser())->parse(['names' => 'Sun'], $dispatcher),
        ] as $call) {
            try {
                $call();
                self::fail('expected ParserException');
            } catch (ParserException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheCreateParserReadsTheBody(): void
    {
        $struct = (new TaxonomyEntryCreateParser())->parse([
            'identifier' => 'wind', 'mainLanguageCode' => 'eng-GB', 'names' => ['eng-GB' => 'Wind', 'fre-FR' => 'Vent'],
            'descriptions' => ['eng-GB' => 'd'], 'parentId' => '7', 'imageContentId' => 12, 'scope' => 'mattcch_group',
        ], $this->createStub(ParsingDispatcher::class));

        self::assertSame(['eng-GB' => 'Wind', 'fre-FR' => 'Vent'], $struct->names);
        self::assertSame(7, $struct->parentId);
        self::assertSame(12, $struct->imageContentId);
        self::assertSame('mattcch_group', $struct->scope);
        self::assertSame('', $struct->taxonomy, 'the taxonomy comes from the URL');
    }

    public function testTheCreateParserRefusesAMissingAttribute(): void
    {
        $this->expectException(ParserException::class);
        (new TaxonomyEntryCreateParser())->parse(['identifier' => 'x'], $this->createStub(ParsingDispatcher::class));
    }

    public function testTheMoveParserReadsTheParent(): void
    {
        $parser = new TaxonomyEntryMoveParser();
        self::assertSame(['parentId' => 5], $parser->parse(['parentId' => '5'], $this->createStub(ParsingDispatcher::class)));
        self::assertSame(['parentId' => null], $parser->parse([], $this->createStub(ParsingDispatcher::class)));
    }
}
