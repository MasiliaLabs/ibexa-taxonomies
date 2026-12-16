<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Masilia\Bundle\IbexaTaxonomies\Twig\TreeConfigExtension;
use Masilia\IbexaTaxonomies\Scope\ScopeFolders;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\View\TaxonomyOfLocation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** The site that the tree of a page opens on: the one of the page when the user may read it, else none (the tree then takes the first readable). */
final class TreeConfigExtensionScopeTest extends TestCase
{
    /** @param list<string> $readable the sites the user may read */
    private function scopeOf(string $pathString, array $readable): ?string
    {
        $configuration = ConfigurationFactory::with(['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']]]);
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturnCallback(static fn (string $remoteId): Location => new Location(['id' => $remoteId === 'taxonomy_tags_site_a_group_folder' ? 40 : 50]));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $target): bool => ($target->scope ?? null) === null || \in_array($target->scope, $readable, true));
        $languages = $this->createStub(LanguageService::class);
        $languages->method('loadLanguages')->willReturn([]);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/x');

        $extension = new TreeConfigExtension(new TaxonomyOfLocation($configuration), $configuration, new TaxonomyAccess($permissions), $languages, $router, new ScopeFolders($configuration, $locations, $repository));
        $content = new Content([
            'versionInfo' => new VersionInfo(['contentInfo' => new ContentInfo(['id' => 7, 'mainLanguageCode' => 'eng-GB'])]),
            'contentType' => new ContentType(['identifier' => 'taxonomy_entry_tags']),
        ]);
        $config = $extension->config(new Location(['id' => 60, 'pathString' => $pathString, 'remoteId' => 'x']), $content);

        self::assertIsArray($config, 'the page is one of a taxonomy the user may read');

        return $config['scope'];
    }

    public function testThePageOpensOnItsSiteWhenTheUserMayReadIt(): void
    {
        self::assertSame('site_a_group', $this->scopeOf('/1/2/40/60/', ['site_a_group', 'site_b_group']));
    }

    public function testAPageOfASiteTheUserMayNotReadHasNoSiteSoTheTreeTakesTheFirstReadable(): void
    {
        self::assertNull($this->scopeOf('/1/2/50/60/', ['site_a_group']));
    }

    public function testTheFolderOfTheTaxonomyIsInNoSite(): void
    {
        self::assertNull($this->scopeOf('/1/2/60/', ['site_a_group']));
    }
}
