<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Bundle;

use Masilia\Bundle\IbexaTaxonomies\Routing\LandingRouteLoader;
use Masilia\Bundle\IbexaTaxonomies\Routing\LandingSettings;
use Masilia\Bundle\IbexaTaxonomies\Twig\LandingExtension;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Tests\Lib\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** The pages of the entries: one route for each address of a taxonomy, the address and the page size of the current siteaccess. */
final class LandingTest extends TestCase
{
    public function testTwoAddressesOfATaxonomyMakeTwoRoutes(): void
    {
        $routes = (new LandingRouteLoader(['topics' => ['topics', 'themes'], 'formats' => ['formats']]))->load('.', LandingRouteLoader::TYPE);

        self::assertSame(
            ['masilia.ibexa_taxonomies.landing.topics.topics', 'masilia.ibexa_taxonomies.landing.topics.themes', 'masilia.ibexa_taxonomies.landing.formats.formats'],
            array_keys($routes->all()),
        );
        $themes = $routes->get('masilia.ibexa_taxonomies.landing.topics.themes');
        self::assertNotNull($themes);
        self::assertSame('/themes/{identifier}', $themes->getPath());
        self::assertSame('themes', $themes->getDefault('pathPrefix'));
        self::assertSame('topics', $themes->getDefault('taxonomy'));
    }

    public function testWithoutAddressThereIsNoRoute(): void
    {
        self::assertCount(0, (new LandingRouteLoader([]))->load('.', LandingRouteLoader::TYPE)->all());
    }

    public function testTheAddressIsTheOneOfTheCurrentSiteaccess(): void
    {
        $settings = new LandingSettings(new ArrayConfigResolver(['masilia_taxonomy.landing.topics.path_prefix' => '/themes/']));

        self::assertSame('themes', $settings->prefixOf('topics'));
        self::assertNull($settings->prefixOf('formats'), 'a taxonomy that the siteaccess does not say has no page');
    }

    public function testAnEmptyAddressIsNoPage(): void
    {
        self::assertNull((new LandingSettings(new ArrayConfigResolver(['masilia_taxonomy.landing.topics.path_prefix' => ''])))->prefixOf('topics'));
    }

    public function testThePageSizeHasADefault(): void
    {
        self::assertSame(12, (new LandingSettings(new ArrayConfigResolver()))->perPageOf('topics'));
        self::assertSame(6, (new LandingSettings(new ArrayConfigResolver(['masilia_taxonomy.landing.topics.per_page' => 6])))->perPageOf('topics'));
    }

    public function testTheTwigFunctionBuildsTheUrlOfTheCurrentAddress(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->expects(self::once())->method('generate')
            ->with('masilia.ibexa_taxonomies.landing.topics.themes', ['identifier' => 'energy'])
            ->willReturn('/themes/energy');
        $extension = new LandingExtension($urls, new LandingSettings(new ArrayConfigResolver(['masilia_taxonomy.landing.topics.path_prefix' => 'themes'])));

        self::assertSame('/themes/energy', $extension->url($this->entry('topics', 'energy')));
    }

    public function testTheTwigFunctionGivesNullWhenTheSiteHasNoPage(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->expects(self::never())->method('generate');

        self::assertNull((new LandingExtension($urls, new LandingSettings(new ArrayConfigResolver())))->url($this->entry('topics', 'energy')));
    }

    private function entry(string $taxonomy, string $identifier): TaxonomyEntry
    {
        $entry = (new ReflectionClass(TaxonomyEntry::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($entry, 'taxonomy'))->setValue($entry, $taxonomy);
        (new ReflectionProperty($entry, 'identifier'))->setValue($entry, $identifier);

        return $entry;
    }
}
