<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationCreateStruct;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\ContentCreateStruct;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use Masilia\IbexaTaxonomies\Tree\ContentEntryWriter;
use PHPUnit\Framework\TestCase;

/** The folder an entry is made under: the one of its site in a taxonomy that has sites, else the one of the taxonomy. */
final class ContentEntryWriterScopeTest extends TestCase
{
    private LocationCreateStruct $locationStruct;

    private function writer(bool $withSites, bool $folderOfSiteExists = true): ContentEntryWriter
    {
        $type = new ContentType(['id' => 7, 'identifier' => 'taxonomy_entry_tags', 'fieldDefinitions' => new FieldDefinitionCollection([
            new FieldDefinition(['identifier' => 'name', 'fieldTypeIdentifier' => 'ibexa_string', 'isTranslatable' => true]),
            new FieldDefinition(['identifier' => 'taxonomy_entry', 'fieldTypeIdentifier' => 'masilia_taxonomy_entry', 'isTranslatable' => false]),
        ])]);
        $this->locationStruct = new LocationCreateStruct();
        $draft = new Content(['versionInfo' => new VersionInfo(['versionNo' => 1, 'contentInfo' => new ContentInfo(['id' => 55])])]);
        $contents = $this->createStub(ContentService::class);
        $contents->method('newContentCreateStruct')->willReturn(new ContentCreateStruct(['contentType' => $type, 'mainLanguageCode' => 'eng-GB']));
        $contents->method('createContent')->willReturnCallback(function ($struct, array $locations) use ($draft): Content {
            $this->locationStruct = $locations[0];

            return $draft;
        });
        $contents->method('publishVersion')->willReturn($draft);
        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentTypeByIdentifier')->willReturn($type);
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturnCallback(static fn (string $remoteId): Location => match (true) {
            $remoteId === 'taxonomy_tags_folder' => new Location(['id' => 2]),
            $remoteId === 'taxonomy_tags_site_a_group_folder' && $folderOfSiteExists => new Location(['id' => 20]),
            default => throw new NotFoundException('location', $remoteId),
        });
        $locations->method('newLocationCreateStruct')->willReturnCallback(static fn (int $parent): LocationCreateStruct => new LocationCreateStruct(['parentLocationId' => $parent]));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());

        $configuration = $withSites ? ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group']]]) : ConfigurationFactory::tags();

        return new ContentEntryWriter($configuration, $contents, $types, $locations, $repository);
    }

    public function testATopEntryOfASiteGoesUnderTheFolderOfTheSite(): void
    {
        $this->writer(true)->create('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, [], null, null, 'site_a_group');

        self::assertSame(20, $this->locationStruct->parentLocationId);
    }

    public function testATopEntryOfATaxonomyWithoutSitesGoesUnderTheFolderOfTheTaxonomy(): void
    {
        $this->writer(false)->create('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, [], null, null);

        self::assertSame(2, $this->locationStruct->parentLocationId);
    }

    public function testASiteWhoseFolderIsNotMadeYetCannotTakeEntries(): void
    {
        $this->expectException(NotFoundException::class);
        $this->writer(true, false)->create('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, [], null, null, 'site_a_group');
    }
}
