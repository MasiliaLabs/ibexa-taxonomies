<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Rest;

use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Rest\Exceptions\Parser as ParserException;
use Ibexa\Contracts\Rest\Input\ParsingDispatcher;
use Ibexa\Rest\Input\Dispatcher as InputDispatcher;
use Masilia\Bundle\IbexaTaxonomies\Rest\Controller\TaxonomyEntryController;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Rest\Parser\TaxonomyEntryCreateParser;
use Masilia\IbexaTaxonomies\Rest\Parser\TaxonomyEntryMoveParser;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;

final class TaxonomyEntryRestTest extends TestCase
{
    private TaxonomyService $service;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $tree = new InMemoryTree();
        $this->service = new TaxonomyService($tree, $tree, new AssignmentGateway($connection), ConfigurationFactory::tags(), new EventDispatcher());
    }

    /** @param mixed $parsed what the body parser returns */
    private function controller(bool $granted = true, mixed $parsed = null): TaxonomyEntryController
    {
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('hasAccess')->willReturn($granted);
        $input = $this->createStub(InputDispatcher::class);
        $input->method('parse')->willReturn($parsed);
        $controller = new TaxonomyEntryController($this->service, $permissions);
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
        self::assertCount(2, $reader->list('tags')->entries);

        $moved = $this->controller(parsed: ['parentId' => $parent->id])->move($this->body('{"parentId": '.$parent->id.'}'), $created->id);
        self::assertSame($parent->id, $moved->parentId);

        $this->controller()->delete($created->id);
        $this->expectException(NotFoundException::class);
        $reader->load($created->id);
    }

    public function testUnknownTaxonomyAndEntryAreNotFound(): void
    {
        foreach ([fn () => $this->controller()->list('nope'), fn () => $this->controller()->load(999), fn () => $this->controller()->loadByIdentifier('tags', 'missing')] as $call) {
            try {
                $call();
                self::fail('expected NotFoundException');
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWithoutThePolicyEveryCallIsRefused(): void
    {
        $denied = $this->controller(granted: false);
        foreach ([fn () => $denied->list('tags'), fn () => $denied->load(1), fn () => $denied->create($this->body(), 'tags'), fn () => $denied->move($this->body(), 1), fn () => $denied->delete(1)] as $call) {
            try {
                $call();
                self::fail('expected UnauthorizedException');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testACreateBodyThatIsNotAnEntryIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->controller(parsed: ['wrong' => true])->create($this->body(), 'tags');
    }

    public function testTheCreateParserReadsTheBody(): void
    {
        $struct = (new TaxonomyEntryCreateParser())->parse([
            'identifier' => 'wind', 'mainLanguageCode' => 'eng-GB', 'names' => ['eng-GB' => 'Wind', 'fre-FR' => 'Vent'],
            'descriptions' => ['eng-GB' => 'd'], 'parentId' => '7', 'imageContentId' => 12,
        ], $this->createStub(ParsingDispatcher::class));

        self::assertSame(['eng-GB' => 'Wind', 'fre-FR' => 'Vent'], $struct->names);
        self::assertSame(7, $struct->parentId);
        self::assertSame(12, $struct->imageContentId);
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
