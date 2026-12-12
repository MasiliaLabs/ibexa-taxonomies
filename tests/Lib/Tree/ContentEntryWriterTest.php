<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationCreateStruct;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationList;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationUpdateStruct;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\ContentCreateStruct;
use Ibexa\Core\Repository\Values\Content\ContentUpdateStruct;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tree\ContentEntryWriter;
use PHPUnit\Framework\TestCase;

final class ContentEntryWriterTest extends TestCase
{
    private ContentEntryWriter $writer;
    private ContentCreateStruct $created;
    private ContentUpdateStruct $updated;
    private LocationCreateStruct $locationStruct;
    /** @var list<array{int, int}> the moves: location id, new parent location id */
    private array $moves = [];
    /** @var list<int> */
    private array $deleted = [];
    /** @var list<array{int, ?int, ?int, ?int}> the location updates: location id, priority, sort field, sort order */
    private array $updates = [];
    /** @var array<int, int> the priority of each location (default 0) */
    private array $priorities = [];
    /** @var array<int, int> the sort field of each location (default: by name) */
    private array $sortFields = [];
    /** @var list<int> the locations below the parent of the entry (content 5, location 50, parent 2) */
    private array $siblings = [];

    protected function setUp(): void
    {
        // The entry type has a translatable name, the not translatable marker field (identifier and parent) and a translatable description; no image field.
        $type = new ContentType([
            'id' => 7,
            'identifier' => 'taxonomy_entry_tags',
            'fieldDefinitions' => new FieldDefinitionCollection([
                new FieldDefinition(['identifier' => 'name', 'fieldTypeIdentifier' => 'ibexa_string', 'isTranslatable' => true]),
                new FieldDefinition(['identifier' => 'taxonomy_entry', 'fieldTypeIdentifier' => 'masilia_taxonomy_entry', 'isTranslatable' => false]),
                new FieldDefinition(['identifier' => 'description', 'fieldTypeIdentifier' => 'ibexa_text', 'isTranslatable' => true]),
            ]),
        ]);

        $this->created = new ContentCreateStruct(['contentType' => $type, 'mainLanguageCode' => 'eng-GB']);
        $this->updated = new ContentUpdateStruct();
        $this->locationStruct = new LocationCreateStruct();

        $draft = new Content(['versionInfo' => new VersionInfo(['versionNo' => 1, 'contentInfo' => new ContentInfo(['id' => 55])])]);
        $contents = $this->createStub(ContentService::class);
        $contents->method('newContentCreateStruct')->willReturn($this->created);
        $contents->method('newContentUpdateStruct')->willReturn($this->updated);
        $contents->method('createContent')->willReturnCallback(function ($struct, array $locations) use ($draft): Content {
            $this->locationStruct = $locations[0];

            return $draft;
        });
        $contents->method('createContentDraft')->willReturn($draft);
        $contents->method('updateContent')->willReturn($draft);
        $contents->method('publishVersion')->willReturn($draft);
        $contents->method('loadContentInfo')->willReturnCallback(static fn (int $id): ContentInfo => new ContentInfo(['id' => $id, 'contentTypeId' => 7, 'mainLocationId' => $id * 10]));
        $contents->method('deleteContent')->willReturnCallback(function (ContentInfo $info): array {
            $this->deleted[] = $info->id;

            return [];
        });

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentTypeByIdentifier')->willReturn($type);
        $types->method('loadContentType')->willReturn($type);

        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturn(new Location(['id' => 2, 'sortField' => Location::SORT_FIELD_NAME, 'sortOrder' => Location::SORT_ORDER_ASC]));
        $locations->method('loadLocation')->willReturnCallback(fn (int $id): Location => new Location(['id' => $id, 'parentLocationId' => 2, 'priority' => $this->priorities[$id] ?? 0, 'sortField' => $this->sortFields[$id] ?? Location::SORT_FIELD_NAME, 'sortOrder' => Location::SORT_ORDER_ASC]));
        $locations->method('loadLocationChildren')->willReturnCallback(fn (): LocationList => new LocationList([
            'locations' => array_map(fn (int $id): Location => new Location(['id' => $id, 'priority' => $this->priorities[$id] ?? 0]), $this->siblings),
            'totalCount' => \count($this->siblings),
        ]));
        $locations->method('newLocationUpdateStruct')->willReturnCallback(static fn (): LocationUpdateStruct => new LocationUpdateStruct());
        $locations->method('updateLocation')->willReturnCallback(function (Location $location, LocationUpdateStruct $struct): Location {
            $this->updates[] = [$location->id, $struct->priority, $struct->sortField, $struct->sortOrder];

            return $location;
        });
        $locations->method('newLocationCreateStruct')->willReturnCallback(static fn (int $parent): LocationCreateStruct => new LocationCreateStruct(['parentLocationId' => $parent]));
        $locations->method('moveSubtree')->willReturnCallback(function (Location $location, Location $parent): void {
            $this->moves[] = [$location->id, $parent->id];
        });

        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());

        $this->writer = new ContentEntryWriter(ConfigurationFactory::tags(), $contents, $types, $locations, $repository);
    }

    private function entry(): TaxonomyEntry
    {
        return new TaxonomyEntry(5, 'tags', 'five', ['eng-GB' => 'Five'], 'eng-GB', null, 1, [], null, ['eng-GB' => 'old']);
    }

    /** @return array<string, array<string, mixed>> the values set in a struct, by field and language */
    private function fields(ContentCreateStruct|ContentUpdateStruct $struct): array
    {
        $out = [];
        foreach ($struct->fields as $field) {
            $out[$field->fieldDefIdentifier][$field->languageCode ?? '-'] = $field->value;
        }

        return $out;
    }

    public function testACreatedEntryGoesUnderItsParentAndFillsTheFieldsOfTheType(): void
    {
        $id = $this->writer->create('tags', 'solar', ['eng-GB' => 'Solar', 'fre-FR' => 'Solaire'], 'eng-GB', 5, ['eng-GB' => 'Sun'], 99, 'remote-x');

        self::assertSame(55, $id);
        self::assertSame(50, $this->locationStruct->parentLocationId, 'the main location of the parent entry (content 5)');
        self::assertSame('remote-x', $this->created->remoteId);
        $fields = $this->fields($this->created);
        self::assertSame(['eng-GB' => 'Solar', 'fre-FR' => 'Solaire'], $fields['name']);
        self::assertEquals(['eng-GB' => new EntryMarkerValue('solar', 5)], $fields['taxonomy_entry'], 'the identifier and the parent, in the main language only: not translatable');
        self::assertSame(['eng-GB' => 'Sun'], $fields['description']);
        self::assertArrayNotHasKey('image', $fields, 'the type has no image field');
    }

    public function testATopEntryGoesUnderTheFolderOfItsTaxonomy(): void
    {
        $this->writer->create('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, [], null, null);

        self::assertSame(2, $this->locationStruct->parentLocationId);
    }

    public function testAnUpdateOnlyTouchesWhatIsGivenAndEmptiesTheDescriptionsLeftOut(): void
    {
        $this->writer->update($this->entry(), null, ['eng-GB' => 'Five!'], ['fre-FR' => 'cinq'], null);

        $fields = $this->fields($this->updated);
        self::assertSame(['eng-GB' => 'Five!'], $fields['name']);
        self::assertArrayNotHasKey('taxonomy_entry', $fields);
        self::assertSame(['fre-FR' => 'cinq', 'eng-GB' => ''], $fields['description'], 'the English description is no longer given: it is emptied');
    }

    public function testMovingMovesTheMainLocationUnderTheParentOrTheFolder(): void
    {
        $this->writer->move($this->entry(), 8);
        $this->writer->move($this->entry(), null);

        self::assertSame([[50, 80], [50, 2]], $this->moves);
        // A moved entry goes last among its new siblings: 20 is the highest priority below its parent here.
        $this->siblings = [60, 70];
        $this->priorities = [60 => 10, 70 => 20];
        $this->updates = [];
        $this->sortFields = [50 => Location::SORT_FIELD_PRIORITY];
        $this->writer->move($this->entry(), 8);
        self::assertSame([[50, 30, null, null]], $this->updates);
    }

    public function testAnOrderSetsThePrioritiesInStepsOfTenAndTheSortOfTheParent(): void
    {
        // Content 5, 6, 7 have the locations 50, 60, 70.
        $this->priorities = [50 => 10, 60 => 30];
        $changed = $this->writer->order('tags', null, [5, 6, 7]);

        // The folder is sorted by name: it takes the priority sort; 50 is in place; 60 and 70 move.
        self::assertSame(3, $changed);
        self::assertSame([[2, null, Location::SORT_FIELD_PRIORITY, Location::SORT_ORDER_ASC], [60, 20, null, null], [70, 30, null, null]], $this->updates);

        $this->updates = [];
        self::assertSame(3, $this->writer->order('tags', null, [5, 6, 7], dryRun: true));
        self::assertSame([], $this->updates, 'a dry run writes nothing');
    }

    public function testANewEntryIsPutLastAndOneThatHasAPriorityIsLeftAlone(): void
    {
        $this->siblings = [51, 60];
        $this->priorities = [51 => 40, 60 => 10];
        $this->writer->placeLast(5);
        self::assertSame([[50, null, Location::SORT_FIELD_PRIORITY, Location::SORT_ORDER_ASC], [50, 50, null, null]], $this->updates);

        $this->updates = [];
        $this->priorities[50] = 5;
        $this->sortFields[50] = Location::SORT_FIELD_PRIORITY;
        $this->writer->placeLast(5);
        self::assertSame([], $this->updates);
    }

    public function testDeletingDeletesTheContent(): void
    {
        $this->writer->delete(5);

        self::assertSame([5], $this->deleted);
    }
}
