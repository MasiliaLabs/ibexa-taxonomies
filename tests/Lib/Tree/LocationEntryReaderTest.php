<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Language;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationList;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Location as LocationValue;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Tests\Lib\FakeEntryTypes;
use Masilia\IbexaTaxonomies\Tree\EntryFactory;
use Masilia\IbexaTaxonomies\Tree\LocationEntryReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Config\Definition\Processor;

/**
 * The tree read by the reader:
 *   folder (location 1)
 *   ├─ A  (content 10)
 *   │   └─ A1 (content 11)
 *   ├─ B  (content 20, hidden: it and what is below are read, flagged hidden, and left out of the lists)
 *   │   └─ B1 (content 21)
 *   ├─ C  (content 30)
 *   └─ a content of another type (content 40): not an entry
 */
final class LocationEntryReaderTest extends TestCase
{
    private const int TYPE = 7;

    /** @var array<int, string> the identifier of each content, changed by a test to show a change of the tree */
    private array $identifiers = [10 => 'a', 11 => 'a1', 20 => 'b', 21 => 'b1', 30 => 'c', 40 => 'other'];

    private int $reads = 0;

    private function location(int $id, int $contentId, int $typeId = self::TYPE, bool $invisible = false): Location
    {
        return new LocationValue(['id' => $id, 'invisible' => $invisible, 'contentInfo' => new ContentInfo(['id' => $contentId, 'contentTypeId' => $typeId])]);
    }

    private function reader(?TagAwareAdapter $cache = null): LocationEntryReader
    {
        $folder = new LocationValue(['id' => 1, 'contentInfo' => new ContentInfo(['id' => 1, 'contentTypeId' => 99])]);
        $children = [
            1 => [$this->location(100, 10), $this->location(200, 20, invisible: true), $this->location(300, 30), $this->location(400, 40, 99)],
            100 => [$this->location(110, 11)],
            200 => [$this->location(210, 21, invisible: true)],
        ];

        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturn($folder);
        $locations->method('loadLocationChildren')->willReturnCallback(function (Location $parent, int $offset = 0) use ($children): LocationList {
            ++$this->reads;

            return new LocationList(['locations' => $offset === 0 ? ($children[$parent->id] ?? []) : [], 'totalCount' => 0]);
        });

        $contents = $this->createStub(ContentService::class);
        $contents->method('loadContentListByContentInfo')->willReturnCallback(function (array $infos): array {
            $byId = [];
            foreach ($infos as $info) {
                $byId[$info->id] = ContentFixtures::content($info->id, $this->identifiers[$info->id], ['eng-GB' => strtoupper($this->identifiers[$info->id])]);
            }

            return $byId;
        });

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentTypeByIdentifier')->willReturn(new ContentType(['id' => self::TYPE, 'identifier' => 'taxonomy_entry_tags']));

        $languages = $this->createStub(LanguageService::class);
        $languages->method('loadLanguages')->willReturn([new Language(['languageCode' => 'eng-GB'])]);

        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());

        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => 'Tags']]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));

        return new LocationEntryReader($configuration, new EntryFactory($configuration), $locations, $contents, $types, $languages, $repository, $cache);
    }

    public function testTheTreeIsReadInTreeOrderWithoutHiddenEntriesAndOtherTypes(): void
    {
        $reader = $this->reader();
        $all = $reader->all('tags');

        self::assertSame([10, 11, 30], array_map(static fn ($entry): int => $entry->id, $all));
        self::assertSame([10, 11, 20, 21, 30], array_map(static fn ($entry): int => $entry->id, $reader->all('tags', true)));
        self::assertSame([false, false, true, true, false], array_map(static fn ($entry): bool => $entry->hidden, $reader->all('tags', true)));
        self::assertSame(3, $reader->count('tags'));
        self::assertSame(5, $reader->count('tags', true));
    }

    public function testTheTreeIsReadInTreeOrder(): void
    {
        $all = $this->reader()->all('tags');

        self::assertSame([10, 11, 30], array_map(static fn ($entry): int => $entry->id, $all));
        self::assertSame(['a', 'a1', 'c'], array_map(static fn ($entry): string => $entry->identifier, $all));
        self::assertSame([null, 10, null], array_map(static fn ($entry): ?int => $entry->parentId, $all));
        self::assertSame([[], [10], []], array_map(static fn ($entry): array => $entry->path, $all));
        self::assertSame([1, 2, 1], array_map(static fn ($entry): int => $entry->level, $all));
    }

    public function testTheEntriesAreFoundByIdentifierIdAndRemoteId(): void
    {
        $reader = $this->reader();

        self::assertSame(11, $reader->findByIdentifier('tags', 'a1')?->id);
        self::assertSame(20, $reader->findByIdentifier('tags', 'b')?->id, 'a hidden entry is still known: a content keeps what it was tagged with');
        self::assertSame(21, $reader->find(21)?->id);
        self::assertSame('c', $reader->find(30)?->identifier);
        self::assertNull($reader->find(40), 'not an entry');
        self::assertSame([11, 30], array_keys($reader->findMany([11, 40, 30])));
        self::assertSame(11, $reader->findByRemoteId('remote-11')?->id);
    }

    public function testTheTreeRelationsAreReadFromTheEntries(): void
    {
        $reader = $this->reader();
        $a = $reader->find(10);
        self::assertNotNull($a);

        self::assertSame([10, 30], array_map(static fn ($entry): int => $entry->id, $reader->roots('tags')));
        self::assertSame([11], array_map(static fn ($entry): int => $entry->id, $reader->children($a)));
        self::assertSame([11], array_map(static fn ($entry): int => $entry->id, $reader->descendants($a)));
        self::assertSame([10, 11], $reader->subtreeIds($a));
        $b = $reader->find(20);
        self::assertNotNull($b);
        self::assertSame([], $reader->children($b), 'the hidden ones are left out of the lists');
        self::assertSame([21], array_map(static fn ($entry): int => $entry->id, $reader->children($b, true)));
        self::assertSame([20, 21], $reader->subtreeIds($b), 'the subtree of a hidden entry still counts its contents');
        self::assertSame([10, 20, 30], array_map(static fn ($entry): int => $entry->id, $reader->roots('tags', true)));
        self::assertSame([30], $reader->subtreeIds($reader->find(30) ?? $a));
    }

    public function testTheTreeIsReadOnceAndAgainAfterAPurge(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter(), new ArrayAdapter());
        $reader = $this->reader($cache);
        $reader->all('tags');
        $reads = $this->reads;

        // Another request (a new reader) finds it in the cache.
        $this->reader($cache)->all('tags');
        self::assertSame($reads, $this->reads);

        $this->identifiers[30] = 'renamed';
        self::assertSame('c', $this->reader($cache)->find(30)?->identifier, 'still what was cached');

        $reader->purge('tags');
        self::assertSame('renamed', $this->reader($cache)->find(30)?->identifier);
        self::assertSame('renamed', $reader->find(30)?->identifier, 'the reader that purged reads again too');
    }
}
