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
use Ibexa\Core\Base\Exceptions\NotFoundException;
use InvalidArgumentException;
use Masilia\IbexaTaxonomies\Setup\TaxonomyInstaller;
use PHPUnit\Framework\TestCase;

final class TaxonomyInstallerTest extends TestCase
{
    /** @param bool $missing whether the repository has none of what the installer looks for */
    private function installer(bool $missing, ?ContentTypeService $types = null, ?ContentService $content = null): TaxonomyInstaller
    {
        $notFound = static fn (): never => throw new NotFoundException('x', 'y');
        $types ??= $this->createStub(ContentTypeService::class);
        $content ??= $this->createStub(ContentService::class);
        $sections = $this->createStub(SectionService::class);
        $roles = $this->createStub(RoleService::class);
        if ($missing) {
            $types->method('loadContentTypeGroupByIdentifier')->willReturnCallback($notFound);
            $types->method('loadContentTypeByIdentifier')->willReturnCallback($notFound);
            $content->method('loadContentByRemoteId')->willReturnCallback($notFound);
            $sections->method('loadSectionByIdentifier')->willReturnCallback($notFound);
            $roles->method('loadRoleByIdentifier')->willReturnCallback($notFound);
        }
        $languages = $this->createStub(LanguageService::class);
        $languages->method('getDefaultLanguageCode')->willReturn('eng-GB');
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));

        return new TaxonomyInstaller(ConfigurationFactory::tags(), $types, $content, $this->createStub(LocationService::class), $sections, $roles, $this->createStub(UserService::class), $languages, $repository);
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
}
