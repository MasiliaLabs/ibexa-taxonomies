<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationCreateStruct;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\ContentCreateStruct;
use Ibexa\Core\Repository\Values\Content\ContentUpdateStruct;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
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

    protected function setUp(): void
    {
        // The entry type has a translatable name, a not translatable identifier and a translatable description; no image field.
        $type = new ContentType([
            'id' => 7,
            'identifier' => 'taxonomy_entry_tags',
            'fieldDefinitions' => new FieldDefinitionCollection([
                new FieldDefinition(['identifier' => 'name', 'isTranslatable' => true]),
                new FieldDefinition(['identifier' => 'identifier', 'isTranslatable' => false]),
                new FieldDefinition(['identifier' => 'description', 'isTranslatable' => true]),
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
        $locations->method('loadLocationByRemoteId')->willReturn(new Location(['id' => 2]));
        $locations->method('loadLocation')->willReturnCallback(static fn (int $id): Location => new Location(['id' => $id]));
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
        self::assertSame(['eng-GB' => 'solar'], $fields['identifier'], 'not translatable: only in the main language');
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
        self::assertArrayNotHasKey('identifier', $fields);
        self::assertSame(['fre-FR' => 'cinq', 'eng-GB' => ''], $fields['description'], 'the English description is no longer given: it is emptied');
    }

    public function testMovingMovesTheMainLocationUnderTheParentOrTheFolder(): void
    {
        $this->writer->move($this->entry(), 8);
        $this->writer->move($this->entry(), null);

        self::assertSame([[50, 80], [50, 2]], $this->moves);
    }

    public function testDeletingDeletesTheContent(): void
    {
        $this->writer->delete(5);

        self::assertSame([5], $this->deleted);
    }
}
