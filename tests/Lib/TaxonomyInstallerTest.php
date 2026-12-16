<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\RoleService;
use Ibexa\Contracts\Core\Repository\SectionService;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinitionCreateStruct;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use InvalidArgumentException;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Setup\TaxonomyInstaller;
use PHPUnit\Framework\TestCase;

final class TaxonomyInstallerTest extends TestCase
{
    /** @param bool $missing whether the repository has none of what the installer looks for */
    private function installer(bool $missing, ?ContentTypeService $types = null, ?ContentService $content = null, ?ContentType $existing = null, ?TaxonomyConfiguration $configuration = null): TaxonomyInstaller
    {
        $notFound = static fn (): never => throw new NotFoundException('x', 'y');
        $types ??= $this->createStub(ContentTypeService::class);
        $content ??= $this->createStub(ContentService::class);
        $sections = $this->createStub(SectionService::class);
        $roles = $this->createStub(RoleService::class);
        if ($missing && $existing === null) {
            $types->method('loadContentTypeByIdentifier')->willReturnCallback($notFound);
        } else {
            $types->method('loadContentTypeByIdentifier')->willReturn($existing ?? $this->type('tags'));
        }
        if ($missing) {
            $types->method('loadContentTypeGroupByIdentifier')->willReturnCallback($notFound);
            $content->method('loadContentByRemoteId')->willReturnCallback($notFound);
            $sections->method('loadSectionByIdentifier')->willReturnCallback($notFound);
            $roles->method('loadRoleByIdentifier')->willReturnCallback($notFound);
        }
        $languages = $this->createStub(LanguageService::class);
        $languages->method('getDefaultLanguageCode')->willReturn('eng-GB');
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));

        return new TaxonomyInstaller($configuration ?? ConfigurationFactory::with(['tags' => 'Tags', 'topics' => 'Topics']), $types, $content, $this->createStub(LocationService::class), $sections, $roles, $this->createStub(UserService::class), $languages, $repository);
    }

    public function testAScopedTaxonomyGetsAFolderPerSite(): void
    {
        $configuration = ConfigurationFactory::with(['topics' => ['label' => 'Topics', 'scopes' => ['site_a_group', 'site_b_group']]]);

        $steps = $this->installer(true, null, null, null, $configuration)->install('topics', 'Topics', true);
        self::assertSame('would create', $steps['folder "taxonomy_topics_site_a_group_folder"']);
        self::assertSame('would create', $steps['folder "taxonomy_topics_site_b_group_folder"']);

        $one = $this->installer(true, null, null, null, $configuration)->install('topics', 'Topics', true, null, ['site_b_group']);
        self::assertArrayNotHasKey('folder "taxonomy_topics_site_a_group_folder"', $one);
        self::assertArrayHasKey('folder "taxonomy_topics_site_b_group_folder"', $one);
    }

    public function testASiteThatIsNotOneOfTheTaxonomyIsRefused(): void
    {
        $configuration = ConfigurationFactory::with(['topics' => ['label' => 'Topics', 'scopes' => ['site_a_group']]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not a site of the taxonomy');
        $this->installer(true, null, null, null, $configuration)->install('topics', 'Topics', true, null, ['regain_group']);
    }

    public function testATaxonomyWithoutSitesGetsNoSiteFolder(): void
    {
        $steps = $this->installer(true)->install('topics', 'Topics', true);

        self::assertCount(5, $steps);
    }

    /** A content type, with the marker field of a taxonomy (none when it is null). */
    private function type(?string $marks, string $identifier = 'taxonomy_entry_tags'): ContentType
    {
        $fields = $marks === null ? [] : [new FieldDefinition(['identifier' => 'taxonomy_entry', 'fieldTypeIdentifier' => 'masilia_taxonomy_entry', 'fieldSettings' => ['taxonomy' => $marks]])];

        return new ContentType(['identifier' => $identifier, 'fieldDefinitions' => new FieldDefinitionCollection($fields)]);
    }

    public function testOnlyAPlainNameCanBeATaxonomy(): void
    {
        foreach (['tags', 'topics_2', 'a'] as $good) {
            self::assertTrue(TaxonomyInstaller::isValidName($good), $good);
        }
        foreach (['', 'Tags', '2fast', 'my-tags', 'with space', str_repeat('a', 36)] as $bad) {
            self::assertFalse(TaxonomyInstaller::isValidName($bad), $bad);
        }
    }

    public function testABadNameIsRefusedBeforeAnythingIsDone(): void
    {
        $types = $this->createMock(ContentTypeService::class);
        $types->expects(self::never())->method('createContentType');

        $this->expectException(InvalidArgumentException::class);
        $this->installer(true, $types)->install('Bad Name', 'Bad', false);
    }

    public function testADryRunSaysWhatWouldBeCreatedAndCreatesNothing(): void
    {
        $types = $this->createMock(ContentTypeService::class);
        $types->expects(self::never())->method('createContentType');
        $types->expects(self::never())->method('createContentTypeGroup');
        $content = $this->createMock(ContentService::class);
        $content->expects(self::never())->method('createContent');

        $steps = $this->installer(true, $types, $content)->install('topics', 'Topics', true);

        self::assertSame(['would create'], array_values(array_unique($steps)));
        self::assertArrayHasKey('content type "taxonomy_entry_topics"', $steps);
        self::assertArrayHasKey('folder "taxonomy_topics_folder"', $steps);
    }

    public function testWhatIsThereIsLeftAsItIs(): void
    {
        $types = $this->createMock(ContentTypeService::class);
        $types->expects(self::never())->method('createContentType');
        $content = $this->createMock(ContentService::class);
        $content->expects(self::never())->method('createContent');

        $steps = $this->installer(false, $types, $content)->install('tags', 'Tags', false);

        self::assertSame(['exists'], array_values(array_unique($steps)));
    }

    public function testATaxonomyThatIsNotConfiguredIsRefusedBeforeAnythingIsDone(): void
    {
        $types = $this->createMock(ContentTypeService::class);
        $types->expects(self::never())->method('createContentType');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not in the configuration');
        $this->installer(true, $types)->install('ghosts', 'Ghosts', false);
    }

    public function testATypeWithoutTheMarkerGetsItAndOneWithItIsLeftAlone(): void
    {
        $steps = $this->installer(false, null, null, $this->type(null))->install('tags', 'Tags', true);
        self::assertSame('would add the marker field', $steps['content type "taxonomy_entry_tags"']);

        $types = $this->createMock(ContentTypeService::class);
        $types->method('newFieldDefinitionCreateStruct')->willReturn(new FieldDefinitionCreateStruct());
        $types->expects(self::once())->method('addFieldDefinition')->with(
            self::anything(),
            self::callback(static fn (FieldDefinitionCreateStruct $struct): bool => $struct->fieldSettings === ['taxonomy' => 'tags'] && $struct->isRequired === false),
        );
        $types->expects(self::once())->method('publishContentTypeDraft');
        $steps = $this->installer(false, $types, null, $this->type(null))->install('tags', 'Tags', false);
        self::assertSame(TaxonomyInstaller::ADDED_MARKER, $steps['content type "taxonomy_entry_tags"']);
    }

    public function testATypeThatMarksAnotherTaxonomyIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already holds the entries of the taxonomy "categories"');
        $this->installer(false, null, null, $this->type('categories'))->install('tags', 'Tags', false);
    }

    public function testANewTypeHasARequiredMarkerAndNoSeparateIdentifierField(): void
    {
        $struct = new \Ibexa\Core\Repository\Values\ContentType\ContentTypeCreateStruct();
        $types = $this->createMock(ContentTypeService::class);
        $calls = 0;
        // not found the first time (the step creates it), found when the type is put in it
        $types->method('loadContentTypeGroupByIdentifier')->willReturnCallback(static function () use (&$calls) {
            if (++$calls === 1) {
                throw new NotFoundException('x', 'y');
            }

            return new \Ibexa\Core\Repository\Values\ContentType\ContentTypeGroup(['id' => 1]);
        });
        // the entry type is missing; the type of the folder is not
        $types->method('loadContentTypeByIdentifier')->willReturnCallback(static fn (string $identifier): ContentType => $identifier === 'taxonomy_entry_topics' ? throw new NotFoundException('x', 'y') : new ContentType(['identifier' => $identifier]));
        $types->method('newContentTypeCreateStruct')->willReturn($struct);
        $types->method('newFieldDefinitionCreateStruct')->willReturnCallback(static fn (string $identifier, string $type): FieldDefinitionCreateStruct => new FieldDefinitionCreateStruct(['identifier' => $identifier, 'fieldTypeIdentifier' => $type]));

        // the folder, the section and the role exist already: only the type is created
        $this->installer(false, $types)->install('topics', 'Topics', false);

        $fields = [];
        foreach ($struct->fieldDefinitions as $definition) {
            $fields[$definition->identifier] = $definition;
        }
        self::assertSame(['name', 'description', 'image', 'taxonomy_entry'], array_keys($fields));
        self::assertTrue($fields['taxonomy_entry']->isRequired);
        self::assertFalse($fields['taxonomy_entry']->isTranslatable);
        self::assertSame(['taxonomy' => 'topics'], $fields['taxonomy_entry']->fieldSettings);
    }
}
