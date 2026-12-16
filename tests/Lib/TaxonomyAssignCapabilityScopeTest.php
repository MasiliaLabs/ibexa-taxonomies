<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteReader;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Capability\TaxonomyAssignCapability;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use PHPUnit\Framework\TestCase;

/** The assistant gives a content the entries of its own site, and only those that the user may read. */
final class TaxonomyAssignCapabilityScopeTest extends TestCase
{
    /** @param list<string> $readable the sites the user may read */
    private function validate(int $entryId, array $readable): ?string
    {
        $configuration = ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]);
        $type = new ContentType(['identifier' => 'article', 'fieldDefinitions' => new FieldDefinitionCollection([
            new FieldDefinition(['identifier' => 'topics', 'fieldTypeIdentifier' => AssignmentType::IDENTIFIER, 'fieldSettings' => ['taxonomy' => 'tags']]),
        ])]);
        $contents = $this->createStub(ContentService::class);
        $contents->method('loadContentInfo')->willReturn(new ContentInfo(['id' => 9, 'contentTypeId' => 3, 'mainLocationId' => 90]));
        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturn($type);
        $taxonomies = $this->createStub(TaxonomyServiceInterface::class);
        $taxonomies->method('loadEntries')->willReturnCallback(static fn (array $ids): array => array_intersect_key([
            1 => new TaxonomyEntry(1, 'tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, 1, [1], scope: 'site_a_group'),
            2 => new TaxonomyEntry(2, 'tags', 'wind', ['eng-GB' => 'Wind'], 'eng-GB', null, 1, [2], scope: 'site_b_group'),
        ], array_flip($ids)));
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocation')->willReturn(new Location(['id' => 90, 'pathString' => '/1/2/62/90/']));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $sites = $this->createStub(SiteReader::class);
        $sites->method('list')->willReturn([new Site('site_a_group', 'A', SiteStatus::Active, 62, 'standard', []), new Site('site_b_group', 'B', SiteStatus::Active, 795, 'standard', [])]);
        $resolver = $this->createStub(PermissionResolver::class);
        $resolver->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $target): bool => ($target->scope ?? null) === null || \in_array($target->scope, $readable, true));

        $capability = new TaxonomyAssignCapability($taxonomies, $contents, $types, new TaxonomyAccess($resolver), new ContentScope($configuration, $locations, $repository, $sites));

        return $capability->validate(['content_id' => 9, 'field_identifier' => 'topics', 'entry_ids' => [$entryId]]);
    }

    public function testAnEntryOfTheSiteOfTheContentIsAccepted(): void
    {
        self::assertNull($this->validate(1, ['site_a_group']));
    }

    public function testAnEntryOfAnotherSiteIsRefused(): void
    {
        self::assertStringContainsString('another site', (string) $this->validate(2, ['site_a_group', 'site_b_group']));
    }

    public function testAnEntryThatTheUserMayNotReadIsRefused(): void
    {
        self::assertStringContainsString('may not read', (string) $this->validate(1, ['site_b_group']));
    }
}
