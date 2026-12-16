<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\Bundle\IbexaTaxonomies\Controller\EntryViewController;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The page of an entry answers on a site that uses the taxonomy: the sites of a scoped taxonomy are its scopes, not the siteaccess list. */
final class EntryViewControllerScopeTest extends TestCase
{
    private function controller(bool $scoped, ?string $currentScope, bool $inSiteaccessList): EntryViewController
    {
        $configuration = $this->createStub(TaxonomyConfigurationInterface::class);
        $configuration->method('isScoped')->willReturn($scoped);
        $configuration->method('getSiteTaxonomies')->willReturn($inSiteaccessList ? ['tags'] : []);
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
            ['tags' => ['path_prefix' => 'tags', 'per_page' => 12]],
        );
    }

    public function testAScopedTaxonomyIsNotUsedOnASiteThatIsNotOneOfItsScopes(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('has no page on this site');
        // The siteaccess list says yes, the scopes say no: the scopes decide.
        $this->controller(true, null, true)(new Request(), 'tags', 'solar');
    }

    public function testAScopedTaxonomyIsUsedOnASiteOfItsScopes(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('no entry');
        $this->controller(true, 'site_a_group', false)(new Request(), 'tags', 'solar');
    }

    public function testATaxonomyWithoutScopesFollowsTheSiteaccessList(): void
    {
        try {
            $this->controller(false, null, false)(new Request(), 'tags', 'solar');
            self::fail('not used here');
        } catch (NotFoundHttpException $e) {
            self::assertStringContainsString('has no page on this site', $e->getMessage());
        }

        $this->expectExceptionMessage('no entry');
        $this->controller(false, null, true)(new Request(), 'tags', 'solar');
    }
}
