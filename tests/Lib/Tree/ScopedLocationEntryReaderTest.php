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
use Symfony\Component\Config\Definition\Processor;

/**
 * A taxonomy with a folder per site:
 *   folder (location 1)
 *   ├─ site A (folder, location 50)
 *   │   └─ X (content 10, identifier "x")
 *   │       └─ X1 (content 11)
 *   ├─ site B (folder, location 60)
 *   │   └─ X (content 20, identifier "x": the same identifier, another site)
 *   └─ L (content 30): directly below the folder of the taxonomy, in no site (what it was before the split)
 */
final class ScopedLocationEntryReaderTest extends TestCase
{
    private const int TYPE = 7;

    private const int FOLDER_TYPE = 99;

    private function location(int $id, int $contentId, string $remoteId, int $typeId = self::TYPE): Location
    {
        return new LocationValue(['id' => $id, 'remoteId' => $remoteId, 'invisible' => false, 'contentInfo' => new ContentInfo(['id' => $contentId, 'contentTypeId' => $typeId])]);
    }

    private function reader(): LocationEntryReader
    {
        $folder = new LocationValue(['id' => 1, 'remoteId' => 'taxonomy_tags_folder', 'contentInfo' => new ContentInfo(['id' => 1, 'contentTypeId' => self::FOLDER_TYPE])]);
        $children = [
            1 => [
                $this->location(50, 5, 'taxonomy_tags_site_a_group_folder', self::FOLDER_TYPE),
                $this->location(60, 6, 'taxonomy_tags_site_b_group_folder', self::FOLDER_TYPE),
                $this->location(300, 30, 'r30'),
            ],
            50 => [$this->location(100, 10, 'r10')],
            100 => [$this->location(110, 11, 'r11')],
            60 => [$this->location(200, 20, 'r20')],
        ];
        $identifiers = [10 => 'x', 11 => 'x1', 20 => 'x', 30 => 'l'];

        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturn($folder);
        $locations->method('loadLocationChildren')->willReturnCallback(static fn (Location $parent, int $offset = 0): LocationList => new LocationList(['locations' => $offset === 0 ? ($children[$parent->id] ?? []) : [], 'totalCount' => 0]));

        $contents = $this->createStub(ContentService::class);
        $contents->method('loadContentListByContentInfo')->willReturnCallback(static function (array $infos) use ($identifiers): array {
            $byId = [];
            foreach ($infos as $info) {
                $byId[$info->id] = ContentFixtures::content($info->id, $identifiers[$info->id], ['eng-GB' => strtoupper($identifiers[$info->id])]);
            }

            return $byId;
        });

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentTypeByIdentifier')->willReturn(new ContentType(['id' => self::TYPE, 'identifier' => 'taxonomy_entry_tags']));
        $languages = $this->createStub(LanguageService::class);
        $languages->method('loadLanguages')->willReturn([new Language(['languageCode' => 'eng-GB'])]);
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());

        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));

        return new LocationEntryReader($configuration, new EntryFactory($configuration), $locations, $contents, $types, $languages, $repository);
    }

    public function testTheEntriesBelowAScopeFolderCarryTheScopeAndTheFolderIsNotAnEntryNorAParent(): void
    {
        $all = $this->reader()->all('tags');

        self::assertSame([10, 11, 20, 30], array_map(static fn ($entry): int => $entry->id, $all));
        self::assertSame(['site_a_group', 'site_a_group', 'site_b_group', null], array_map(static fn ($entry): ?string => $entry->scope, $all));
        self::assertSame([null, 10, null, null], array_map(static fn ($entry): ?int => $entry->parentId, $all), 'the folder of a site is not the parent of its top entries');
        self::assertSame([[], [10], [], []], array_map(static fn ($entry): array => $entry->path, $all));
        self::assertSame([1, 2, 1, 1], array_map(static fn ($entry): int => $entry->level, $all));
    }

    public function testTheListsCanBeLimitedToAScope(): void
    {
        $reader = $this->reader();

        self::assertSame([10, 11], array_map(static fn ($entry): int => $entry->id, $reader->all('tags', false, 'site_a_group')));
        self::assertSame([20], array_map(static fn ($entry): int => $entry->id, $reader->roots('tags', false, 'site_b_group')));
        self::assertSame(2, $reader->count('tags', false, 'site_a_group'));
        self::assertSame(4, $reader->count('tags'));
    }

    public function testTheSameIdentifierIsFoundInEachScope(): void
    {
        $reader = $this->reader();

        self::assertSame(10, $reader->findInScope('tags', 'x', 'site_a_group')?->id);
        self::assertSame(20, $reader->findInScope('tags', 'x', 'site_b_group')?->id);
        self::assertNull($reader->findInScope('tags', 'x', null), 'the entry of no site does not have it');
        self::assertSame(30, $reader->findInScope('tags', 'l', null)?->id);
        self::assertNull($reader->findInScope('tags', 'l', 'site_a_group'));
    }
}
