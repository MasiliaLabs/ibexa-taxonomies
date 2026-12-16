<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteReader;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Masilia\IbexaTaxonomies\Service\BulkAssigner;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Config\Definition\Processor;

/** An entry of a site is not added to a content of another site. */
final class BulkAssignerScopeTest extends TestCase
{
    public function testAnEntryIsNotAddedToAContentOfAnotherSite(): void
    {
        $result = $this->apply(false);

        self::assertSame([], $result['done']);
        self::assertSame('The entry belongs to another site than this content.', $result['skipped'][7]);
    }

    public function testAnEntryIsAddedToAContentThatHasALocationInItsSite(): void
    {
        $result = $this->apply(true);

        // It went past the check of the site (the content service is a stub that refuses the draft).
        self::assertSame('draft', $result['skipped'][7]);
    }

    /**
     * @return array{done: list<int>, skipped: array<int, string>}
     */
    private function apply(bool $alsoInSiteOfTheEntry): array
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocation')->willReturn(new Location(['id' => 100, 'pathString' => '/1/2/795/100/']));
        // A second location of the content, in the site of the entry (root 62).
        $locations->method('loadLocations')->willReturn($alsoInSiteOfTheEntry ? [new Location(['id' => 101, 'pathString' => '/1/2/62/101/'])] : []);
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $reader = $this->createStub(SiteReader::class);
        $reader->method('list')->willReturn([new Site('site_a_group', 'A', SiteStatus::Active, 62, 'standard', []), new Site('site_b_group', 'B', SiteStatus::Active, 795, 'standard', [])]);

        $definition = new FieldDefinition(['identifier' => 'taxonomy_tags', 'fieldTypeIdentifier' => AssignmentType::IDENTIFIER, 'fieldSettings' => ['taxonomy' => 'tags', 'rootEntryId' => 0, 'maxEntries' => 0]]);
        $contents = $this->createStub(ContentService::class);
        $contents->method('loadContentInfo')->willReturn(new ContentInfo(['id' => 7, 'contentTypeId' => 3, 'mainLocationId' => 100, 'mainLanguageCode' => 'eng-GB']));
        $contents->method('createContentDraft')->willThrowException(new RuntimeException('draft'));
        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturn(new ContentType(['fieldDefinitions' => new FieldDefinitionCollection([$definition])]));

        $assigner = new BulkAssigner($contents, $types, new ContentScope($configuration, $locations, $repository, $reader));
        $entry = new TaxonomyEntry(1, 'tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, 1, [], null, [], null, false, 'site_a_group');

        return $assigner->apply($entry, 'taxonomy_tags', [7], true);
    }
}
