<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Persistence\Content\Handler as ContentHandler;
use Ibexa\Contracts\Core\Persistence\Handler as PersistenceHandler;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\Base\Exceptions\NotFoundException as CoreNotFoundException;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Ibexa\Core\Repository\Values\User\User;
use Ibexa\Core\Search\Common\BackgroundIndexer;
use Masilia\Bundle\IbexaTaxonomies\Command\MoveEntriesCommand;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Persistence\EntryParentGateway;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Setup\EntryCopier;
use Masilia\IbexaTaxonomies\Setup\EntryMover;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** The map of moves, read by the command: a move to another taxonomy, a merge, a second run, and what it refuses. */
final class MoveEntriesCommandTest extends TestCase
{
    private Connection $connection;

    private InMemoryTree $tree;

    private CommandTester $tester;

    /** @var list<int> the contents handed to the indexer */
    private array $indexed = [];

    private string $map;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE ibexa_content_field (id INT NOT NULL, version INT NOT NULL, contentobject_id INT NOT NULL, language_code VARCHAR(20) NOT NULL, content_type_field_definition_id INT NOT NULL)');
        foreach ([1, 2] as $content) {
            $this->connection->insert('ibexa_content_field', ['id' => 100 + $content, 'version' => 1, 'contentobject_id' => $content, 'language_code' => 'eng-GB', 'content_type_field_definition_id' => 10]);
            $this->connection->insert('ibexa_content_field', ['id' => 200 + $content, 'version' => 1, 'contentobject_id' => $content, 'language_code' => 'eng-GB', 'content_type_field_definition_id' => 20]);
        }
        $configuration = ConfigurationFactory::with([
            'topics' => ['label' => 'Topics', 'scopes' => ['site_a_group', 'site_b_group']],
            'formats' => ['label' => 'Formats', 'scopes' => ['site_a_group', 'site_b_group']],
        ]);
        $this->tree = new InMemoryTree();
        $gateway = new AssignmentGateway($this->connection);
        $service = new TaxonomyService($this->tree, $this->tree, $gateway, $configuration, new EventDispatcher());
        $mover = new EntryMover($this->tree, $service, $gateway, new EntryCopier($service));

        $summit = $this->tree->create('topics', 'summit', ['eng-GB' => 'Summit'], 'eng-GB', null, [], null, null, 'site_a_group');
        $policy = $this->tree->create('topics', 'policy', ['eng-GB' => 'Policy'], 'eng-GB', null, [], null, null, 'site_a_group');
        $this->tree->create('topics', 'summit', ['eng-GB' => 'Summit'], 'eng-GB', null, [], null, null, 'site_b_group');
        $this->tree->create('formats', 'declaration', ['eng-GB' => 'Declaration'], 'eng-GB', null, [], null, null, 'site_a_group');
        $this->connection->insert('masilia_taxonomy_assignments', ['entry_id' => $summit, 'content_id' => 1, 'version_no' => 1, 'field_id' => 101]);
        $this->connection->insert('masilia_taxonomy_assignments', ['entry_id' => $policy, 'content_id' => 2, 'version_no' => 1, 'field_id' => 102]);

        $type = new ContentType(['fieldDefinitions' => new FieldDefinitionCollection([
            new FieldDefinition(['id' => 10, 'identifier' => 'taxonomy_topics', 'fieldTypeIdentifier' => AssignmentType::IDENTIFIER, 'fieldSettings' => ['taxonomy' => 'topics']]),
            new FieldDefinition(['id' => 20, 'identifier' => 'taxonomy_format', 'fieldTypeIdentifier' => AssignmentType::IDENTIFIER, 'fieldSettings' => ['taxonomy' => 'formats']]),
        ])]);
        $contents = $this->createStub(ContentService::class);
        $contents->method('loadContentInfo')->willReturn(new ContentInfo(['contentTypeId' => 7]));
        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturn($type);
        $contentHandler = $this->createStub(ContentHandler::class);
        $contentHandler->method('loadContentInfo')->willReturnCallback(function (int $id): \Ibexa\Contracts\Core\Persistence\Content\ContentInfo {
            $this->indexed[] = $id;

            return new \Ibexa\Contracts\Core\Persistence\Content\ContentInfo();
        });
        $persistence = $this->createStub(PersistenceHandler::class);
        $persistence->method('contentHandler')->willReturn($contentHandler);
        $reindexer = new EntryReindexer($gateway, $this->createStub(BackgroundIndexer::class), $persistence);
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $users = $this->createStub(UserService::class);
        $users->method('loadUserByLogin')->willReturnCallback(static fn (string $login): User => $login === 'admin' ? new User() : throw new CoreNotFoundException('user', $login));

        $command = new MoveEntriesCommand($mover, $this->tree, $configuration, $contents, $types, $reindexer, new EntryParentGateway($this->connection, new TagAwareAdapter(new ArrayAdapter())), $repository, $this->createStub(PermissionResolver::class), $users);
        $this->tester = new CommandTester($command);
        $this->map = (string) tempnam(sys_get_temp_dir(), 'map');
    }

    protected function tearDown(): void
    {
        @unlink($this->map);
    }

    private function execute(string $yaml, array $options = []): int
    {
        file_put_contents($this->map, $yaml);

        return $this->tester->execute(['map' => $this->map] + $options);
    }

    public function testAnEntryIsMovedToAnotherTaxonomyAndAMapLineCanMergeIntoAnEntry(): void
    {
        $status = $this->execute("- { from: topics:summit, to: formats, scope: site_a_group }\n- { from: topics:policy, into: formats:declaration, scope: site_a_group }\n");

        self::assertSame(Command::SUCCESS, $status, $this->tester->getDisplay());
        self::assertNull($this->tree->findInScope('topics', 'summit', 'site_a_group'));
        self::assertNotNull($this->tree->findInScope('formats', 'summit', 'site_a_group'));
        self::assertNotNull($this->tree->findInScope('topics', 'summit', 'site_b_group'), 'the other site was not asked for');
        self::assertNull($this->tree->findInScope('topics', 'policy', 'site_a_group'));
        $declaration = $this->tree->findInScope('formats', 'declaration', 'site_a_group');
        self::assertSame($declaration?->id, (int) $this->connection->fetchOne('SELECT entry_id FROM masilia_taxonomy_assignments WHERE content_id = 2'));
        self::assertSame(202, (int) $this->connection->fetchOne('SELECT field_id FROM masilia_taxonomy_assignments WHERE content_id = 2'), 'in the field of the target taxonomy');
        self::assertEqualsCanonicalizing([1, 2], $this->indexed);
    }

    public function testWithoutAScopeEverySiteOfTheTaxonomyIsLookedAt(): void
    {
        self::assertSame(Command::SUCCESS, $this->execute("- { from: topics:summit, to: formats }\n"));

        self::assertNull($this->tree->findInScope('topics', 'summit', 'site_a_group'));
        self::assertNull($this->tree->findInScope('topics', 'summit', 'site_b_group'));
        self::assertNotNull($this->tree->findInScope('formats', 'summit', 'site_b_group'));
    }

    public function testASecondRunHasNothingToDoAndADryRunChangesNothing(): void
    {
        $map = "- { from: topics:summit, to: formats, scope: site_a_group }\n";
        self::assertSame(Command::SUCCESS, $this->execute($map, ['--dry-run' => true]));
        self::assertNotNull($this->tree->findInScope('topics', 'summit', 'site_a_group'));
        self::assertSame([], $this->indexed);

        self::assertSame(Command::SUCCESS, $this->execute($map));
        $this->indexed = [];
        self::assertSame(Command::SUCCESS, $this->execute($map), 'found nothing to move');
        self::assertSame([], $this->indexed);
    }

    public function testAMapThatIsNotUnderstoodIsRefused(): void
    {
        self::assertSame(Command::INVALID, $this->execute("- { from: summit, to: formats }\n"));
        self::assertStringContainsString('<taxonomy>:<identifier>', $this->tester->getDisplay());

        self::assertSame(Command::INVALID, $this->execute("- { from: topics:summit, to: nowhere }\n"));
        self::assertStringContainsString('Unknown taxonomy', $this->tester->getDisplay());

        self::assertSame(Command::INVALID, $this->execute("- { from: topics:summit, to: formats }\n", ['--user' => 'nobody']));
    }

    public function testTheLinesDoneBeforeAnErrorAreStillShown(): void
    {
        $status = $this->execute("- { from: topics:summit, to: formats, scope: site_a_group }\n- { from: topics:policy, to: nowhere }\n");

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('Unknown taxonomy', $this->tester->getDisplay());
        self::assertStringContainsString('summit', $this->tester->getDisplay(), 'the first line was done: its row is printed');
        self::assertNotNull($this->tree->findInScope('formats', 'summit', 'site_a_group'));
    }
}
