<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Masilia\IbexaTaxonomies\Setup\EntryCopier;
use Masilia\IbexaTaxonomies\Setup\EntryMover;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Two taxonomies with a site each: in "topics" there are summit (site A), policy (site A) and a parent with a child. The contents have the
 * field of "topics" (definition 10) and the one of "formats" (definition 20); the field ids are 100 + content for topics and 200 + content for formats.
 */
final class EntryMoverTest extends TestCase
{
    private Connection $connection;

    private InMemoryTree $tree;

    private EntryMover $mover;

    private int $summit;

    private int $policy;

    private int $parent;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE masilia_taxonomy_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_id INT NOT NULL, content_id INT NOT NULL, version_no INT NOT NULL, field_id INT NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE ibexa_content_field (id INT NOT NULL, version INT NOT NULL, contentobject_id INT NOT NULL, language_code VARCHAR(20) NOT NULL, content_type_field_definition_id INT NOT NULL)');
        // Contents 1, 2 and 3: both fields in version 1; content 2 also in version 2; content 3 has no field of "formats" in version 1 (the field was added later).
        foreach ([1 => [1, 2], 2 => [1, 2], 3 => [1, 2]] as $content => $versions) {
            foreach ($versions as $version) {
                $this->connection->insert('ibexa_content_field', ['id' => 100 + $content, 'version' => $version, 'contentobject_id' => $content, 'language_code' => 'eng-GB', 'content_type_field_definition_id' => 10]);
                if ($content !== 3 || $version === 2) {
                    $this->connection->insert('ibexa_content_field', ['id' => 200 + $content, 'version' => $version, 'contentobject_id' => $content, 'language_code' => 'eng-GB', 'content_type_field_definition_id' => 20]);
                }
            }
        }
        $configuration = ConfigurationFactory::with([
            'topics' => ['label' => 'Topics', 'scopes' => ['site_a_group', 'site_b_group']],
            'formats' => ['label' => 'Formats', 'scopes' => ['site_a_group', 'site_b_group']],
        ]);
        $this->tree = new InMemoryTree();
        $gateway = new AssignmentGateway($this->connection);
        $service = new TaxonomyService($this->tree, $this->tree, $gateway, $configuration, new EventDispatcher());
        $this->mover = new EntryMover($this->tree, $service, $gateway, new EntryCopier($service));

        $this->summit = $this->tree->create('topics', 'summit', ['eng-GB' => 'Summit'], 'eng-GB', null, ['eng-GB' => 'A summit'], null, null, 'site_a_group');
        $this->policy = $this->tree->create('topics', 'policy', ['eng-GB' => 'Policy'], 'eng-GB', null, [], null, null, 'site_a_group');
        $this->parent = $this->tree->create('topics', 'energy', ['eng-GB' => 'Energy'], 'eng-GB', null, [], null, null, 'site_a_group');
        $this->tree->create('topics', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', $this->parent, [], null, null, 'site_a_group');
        // content 1: summit; content 2: summit (two versions) and policy; content 3: summit (its version 1 has no field of "formats").
        foreach ([[1, 1, $this->summit], [2, 1, $this->summit], [2, 2, $this->summit], [2, 2, $this->policy], [3, 1, $this->summit], [3, 2, $this->summit]] as [$content, $version, $entry]) {
            $this->connection->insert('masilia_taxonomy_assignments', ['entry_id' => $entry, 'content_id' => $content, 'version_no' => $version, 'field_id' => 100 + $content]);
        }
    }

    /** @return list<array{int, int, int, int}> entry, content, version, field */
    private function rows(): array
    {
        return array_map(static fn (array $r): array => [(int) $r['entry_id'], (int) $r['content_id'], (int) $r['version_no'], (int) $r['field_id']], $this->connection->fetchAllAssociative('SELECT entry_id, content_id, version_no, field_id FROM masilia_taxonomy_assignments ORDER BY content_id, version_no, entry_id'));
    }

    public function testAnEntryIsCopiedToTheOtherTaxonomyAndTheContentsFollowInTheFieldOfThatTaxonomy(): void
    {
        $touched = [];
        $result = $this->mover->move($this->tree->find($this->summit) ?? self::fail(), 'formats', null, static fn (): int => 20, false, static function (array $ids) use (&$touched): void {
            $touched = $ids;
        });

        $copy = $this->tree->findInScope('formats', 'summit', 'site_a_group');
        self::assertNotNull($copy, 'a copy, in the same site and with the same identifier');
        self::assertSame('Summit', $copy->getName());
        self::assertSame(['eng-GB' => 'A summit'], $copy->descriptions);
        self::assertNull($this->tree->find($this->summit), 'the original is deleted');
        self::assertSame([1, 2, 3], $touched);
        self::assertSame(['contents' => [1, 2, 3], 'rows' => 4, 'dropped' => 1, 'created' => true], $result);
        // The history follows (content 2 version 1 and 2); content 3 version 1 had no field of "formats": that row is dropped.
        self::assertSame([[$copy->id, 1, 1, 201], [$copy->id, 2, 1, 202], [$this->policy, 2, 2, 102], [$copy->id, 2, 2, 202], [$copy->id, 3, 2, 203]], $this->sorted($this->rows()));
    }

    /**
     * @param list<array{int, int, int, int}> $rows
     *
     * @return list<array{int, int, int, int}>
     */
    private function sorted(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => [$a[1], $a[2], $a[3]] <=> [$b[1], $b[2], $b[3]]);

        return $rows;
    }

    public function testAnEntryThatIsThereAlreadyTakesTheContentsAndNothingIsDuplicated(): void
    {
        $other = $this->tree->create('formats', 'conference', ['eng-GB' => 'Conference'], 'eng-GB', null, [], null, null, 'site_a_group');
        // Content 1 has the target already (a duplicate would break the key of the row).
        $this->connection->insert('masilia_taxonomy_assignments', ['entry_id' => $other, 'content_id' => 1, 'version_no' => 1, 'field_id' => 201]);

        $result = $this->mover->move($this->tree->find($this->summit) ?? self::fail(), 'formats', 'conference', static fn (): int => 20, false);

        self::assertFalse($result['created']);
        self::assertSame(['contents' => [1, 2, 3], 'rows' => 3, 'dropped' => 2, 'created' => false], $result, 'content 1 had it, content 3 version 1 has no field');
        self::assertCount(1, array_filter($this->rows(), static fn (array $r): bool => $r[0] === $other && $r[1] === 1 && $r[2] === 1), 'content 1 has the target once');
        self::assertNull($this->tree->find($this->summit));
    }

    public function testDryRunChangesNothing(): void
    {
        $before = $this->rows();
        $result = $this->mover->move($this->tree->find($this->summit) ?? self::fail(), 'formats', null, static fn (): int => 20, true);

        self::assertSame($before, $this->rows());
        self::assertNotNull($this->tree->find($this->summit));
        self::assertNull($this->tree->findInScope('formats', 'summit', 'site_a_group'));
        self::assertSame(5, $result['rows']);
    }

    public function testAContentTypeWithoutTheFieldOfTheTargetTaxonomyRefusesTheWholeMove(): void
    {
        $before = $this->rows();
        try {
            $this->mover->move($this->tree->find($this->summit) ?? self::fail(), 'formats', null, static fn (int $content): ?int => $content === 2 ? null : 20, false);
            self::fail('expected a refusal');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('no field for the taxonomy "formats"', $e->getMessage());
        }

        self::assertSame($before, $this->rows(), 'nothing was changed');
        self::assertNotNull($this->tree->find($this->summit));
        self::assertNull($this->tree->findInScope('formats', 'summit', 'site_a_group'));
    }

    public function testAnEntryWithEntriesBelowItIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has entries below it');
        $this->mover->move($this->tree->find($this->parent) ?? self::fail(), 'formats', null, static fn (): int => 20, false);
    }

    public function testAnEntryThatHasAParentIsNotCopiedToTheTopOfAnotherTaxonomy(): void
    {
        $child = $this->tree->findInScope('topics', 'solar', 'site_a_group') ?? self::fail();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has a parent');
        $this->mover->move($child, 'formats', null, static fn (): int => 20, false);
    }

    public function testAMergeNeedsTheTargetEntryToExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('There is no entry "nope"');
        $this->mover->move($this->tree->find($this->summit) ?? self::fail(), 'formats', 'nope', static fn (): int => 20, false);
    }
}
