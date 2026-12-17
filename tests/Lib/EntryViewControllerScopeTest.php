<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\Bundle\IbexaTaxonomies\Controller\EntryViewController;
use Masilia\Bundle\IbexaTaxonomies\Routing\LandingSettings;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The page of an entry answers on a site that has the taxonomy: the sites that list a scoped one, every site for a shared one. */
final class EntryViewControllerScopeTest extends TestCase
{
    private function controller(bool $scoped, ?string $currentScope, string $prefix = 'tags'): EntryViewController
    {
        $configuration = $this->createStub(TaxonomyConfigurationInterface::class);
        $configuration->method('isScoped')->willReturn($scoped);
        $scopes = $this->createStub(ScopeResolverInterface::class);
        $scopes->method('currentScope')->willReturn($currentScope);
        $taxonomies = $this->createStub(TaxonomyServiceInterface::class);
        $taxonomies->method('loadEntryByIdentifier')->willThrowException(new TaxonomyEntryNotFound('no entry'));

        return new EntryViewController(
            $taxonomies,
            $configuration,
            $this->createStub(SearchService::class),
            $this->createStub(ContentService::class),
            $this->createStub(ConfigResolverInterface::class),
            $scopes,
            new LandingSettings(new ArrayConfigResolver(['masilia_taxonomy.landing.tags.path_prefix' => $prefix])),
        );
    }

    public function testAScopedTaxonomyIsNotUsedOnASiteThatIsNotOneOfItsScopes(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('has no page on this site');
        $this->controller(true, null)(new Request(), 'tags', 'solar', 'tags');
    }

    public function testAScopedTaxonomyIsUsedOnASiteOfItsScopes(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('no entry');
        $this->controller(true, 'site_a_group')(new Request(), 'tags', 'solar', 'tags');
    }

    public function testAnAddressOfAnotherSiteaccessIsNotAPageHere(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('has no page on this site');
        // This site says `tags`: the route of `/themes/..` (another siteaccess's address) is a 404 here.
        $this->controller(false, null)(new Request(), 'tags', 'solar', 'themes');
    }

    public function testATaxonomyWithAnEmptyAddressOnThisSiteHasNoPage(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('has no page on this site');
        $controller = $this->controller(false, null, '');
        $controller(new Request(), 'tags', 'solar', 'tags');
    }

    public function testASharedTaxonomyHasItsPageOnEverySite(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('no entry');
        $this->controller(false, null)(new Request(), 'tags', 'solar', 'tags');
    }
}
