<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforePublishVersionEvent;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteReader;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Event\AssignmentScopeGuardSubscriber;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

/** Publishing a content whose field holds an entry of another site is refused, however the content got there. */
final class AssignmentScopeGuardSubscriberTest extends TestCase
{
    /** @param list<int> $entryIds the content is in site A (root 62), its draft has no location when $draft */
    private function publish(array $entryIds, bool $draft = false, string $taxonomy = 'tags', bool $alsoInB = false): void
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']], 'categories' => 'Categories']]]);
        $configuration = new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));

        $definition = new FieldDefinition(['identifier' => 'taxonomy_field', 'fieldTypeIdentifier' => AssignmentType::IDENTIFIER, 'fieldSettings' => ['taxonomy' => $taxonomy]]);
        $type = new ContentType(['id' => 3, 'identifier' => 'article', 'fieldDefinitions' => new FieldDefinitionCollection([$definition])]);
        $info = new ContentInfo(['id' => 9, 'contentTypeId' => 3, 'mainLocationId' => $draft ? null : 90]);
        $version = new VersionInfo(['versionNo' => 1, 'contentInfo' => $info]);
        $content = $this->createStub(Content::class);
        $content->method('getFieldValue')->willReturn(new Value($entryIds));

        $contents = $this->createStub(ContentService::class);
        $contents->method('loadContentByVersionInfo')->willReturn($content);
        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturn($type);
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocation')->willReturn(new Location(['id' => 90, 'pathString' => '/1/2/62/90/']));
        // $alsoInB: the content has a second location, in the site B (root 795)
        $locations->method('loadLocations')->willReturn($alsoInB ? [new Location(['id' => 91, 'pathString' => '/1/2/795/91/'])] : []);
        $locations->method('loadParentLocationsForDraftContent')->willReturn($alsoInB ? [new Location(['id' => 62, 'pathString' => '/1/2/62/']), new Location(['id' => 795, 'pathString' => '/1/2/795/'])] : [new Location(['id' => 62, 'pathString' => '/1/2/62/'])]);
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $reader = $this->createStub(EntryReader::class);
        $entries = [
            1 => new TaxonomyEntry(1, 'tags', 'a', ['eng-GB' => 'A'], 'eng-GB', null, 1, [], null, [], null, false, 'site_a_group'),
            2 => new TaxonomyEntry(2, 'tags', 'b', ['eng-GB' => 'B'], 'eng-GB', null, 1, [], null, [], null, false, 'site_b_group'),
            3 => new TaxonomyEntry(3, 'tags', 'old', ['eng-GB' => 'Old'], 'eng-GB', null, 1, []),
            4 => new TaxonomyEntry(4, 'tags', 'c', ['eng-GB' => 'C'], 'eng-GB', null, 1, [], null, [], null, false, 'site_c_group'),
        ];
        $reader->method('findMany')->willReturnCallback(static fn (array $ids): array => array_intersect_key($entries, array_flip($ids)));
        $sites = $this->createStub(SiteReader::class);
        $sites->method('list')->willReturn([new Site('site_a_group', 'A', SiteStatus::Active, 62, 'standard', []), new Site('site_b_group', 'B', SiteStatus::Active, 795, 'standard', [])]);

        $subscriber = new AssignmentScopeGuardSubscriber($configuration, $reader, new ContentScope($configuration, $locations, $repository, $sites), $contents, $types, $repository);
        $subscriber->onBeforePublish(new BeforePublishVersionEvent($version, []));
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testTheEntriesOfTheSiteOfTheContentAreAccepted(): void
    {
        $this->publish([1]);
        $this->publish([1], true);
    }

    public function testAnEntryOfAnotherSiteIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('belongs to another site');
        $this->publish([1, 2]);
    }

    public function testTheSiteOfADraftWithNoLocationYetComesFromItsParent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->publish([2], true);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testAnEntryInNoSiteYetAndATaxonomyWithoutSitesAreLeftAlone(): void
    {
        $this->publish([3]);
        $this->publish([2], false, 'categories');
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testAContentInTwoSitesMayCarryTheEntriesOfBoth(): void
    {
        $this->publish([1, 2], false, 'tags', true);
        $this->publish([1, 2], true, 'tags', true);
    }

    public function testTheMessageNamesEverySiteOfTheContent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('site_a_group, site_b_group');
        $this->publish([4], false, 'tags', true);
    }
}
