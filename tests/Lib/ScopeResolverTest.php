<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaSites\CurrentSite;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Scope\ScopeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class ScopeResolverTest extends TestCase
{
    private function configuration(): TaxonomyConfiguration
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => [
            'tags' => ['label' => 'Tags', 'scopes' => ['site_group', 'mattcch_group']],
            'categories' => 'Categories',
        ]]]);

        return new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
    }

    /** @param list<string> $groups */
    private function resolver(?string $siteaccess, array $groups = [], ?string $site = null, bool $withRegistry = true): ScopeResolver
    {
        $service = $this->createStub(SiteAccessServiceInterface::class);
        $service->method('getCurrent')->willReturn($siteaccess === null ? null : new SiteAccess($siteaccess, 'test', null, null, $groups));

        $current = null;
        if ($withRegistry) {
            $current = $this->createStub(CurrentSite::class);
            $current->method('site')->willReturn($site === null ? null : new Site($site, $site, SiteStatus::Active, 2, 'standard', []));
        }

        return new ScopeResolver($this->configuration(), $service, $current);
    }

    public function testTheScopesOfATaxonomyAreItsSiteGroupsAndTheFolderIsNamedAfterThem(): void
    {
        $configuration = $this->configuration();

        self::assertSame(['site_group', 'mattcch_group'], $configuration->getScopes('tags'));
        self::assertTrue($configuration->isScoped('tags'));
        self::assertSame('taxonomy_tags_mattcch_group_folder', $configuration->getScopeFolderRemoteId('tags', 'mattcch_group'));
        self::assertSame([], $configuration->getScopes('categories'));
        self::assertFalse($configuration->isScoped('categories'));
    }

    public function testATaxonomyWithoutScopesHasNoScope(): void
    {
        self::assertNull($this->resolver('mattcch', ['mattcch_group'], 'mattcch_group')->currentScope('categories'));
    }

    public function testTheSiteOfTheRegistryIsTheScopeOfAFrontSiteaccess(): void
    {
        self::assertSame('mattcch_group', $this->resolver('mattcch_fr', ['frontend_group'], 'mattcch_group')->currentScope('tags'));
    }

    public function testAnAdminSiteaccessHasNoScopeWhateverItsSiteIs(): void
    {
        // In the admin the site comes from what the user may read, not from the admin host that was opened.
        self::assertNull($this->resolver('admin_mattcch', ['admin_group'], 'mattcch_group')->currentScope('tags'));
        self::assertNull($this->resolver('admin_mattcch', ['admin_group', 'mattcch_group'], null, false)->currentScope('tags'));
    }

    public function testWithoutTheRegistryTheGroupsOfTheSiteaccessAreUsed(): void
    {
        $resolver = $this->resolver('mattcch_fr', ['mattcch_group', 'frontend_group'], null, false);

        self::assertSame('mattcch_group', $resolver->currentScope('tags'));
    }

    public function testASiteThatIsNotAScopeOfTheTaxonomyFallsBackToTheGroupsThenToNone(): void
    {
        self::assertSame('site_group', $this->resolver('site', ['site_group'], 'regain_group')->currentScope('tags'));
        self::assertNull($this->resolver('admin', ['admin_group'], null)->currentScope('tags'));
        self::assertNull($this->resolver('admin', ['admin_group'], 'regain_group')->currentScope('tags'), 'a site that has no folder in the taxonomy');
    }

    public function testNoSiteaccessMeansNoScope(): void
    {
        self::assertNull($this->resolver(null)->currentScope('tags'));
    }
}
