<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Twig;

use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Masilia\Bundle\IbexaTaxonomies\Controller\TaxonomyTreeApiController;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Scope\ScopeFolders;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\View\TaxonomyOfLocation;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * For the template of the admin view of a taxonomy folder or entry: what the script of the taxonomy tree is given (`masilia_taxonomy_tree`).
 * The addresses of the pages are built here by the router of the admin (its siteaccess prefix included) with placeholders for the ids,
 * that the script fills.
 *
 * @internal
 */
final class TreeConfigExtension extends AbstractExtension
{
    private const int CONTENT = 999999991;
    private const int LOCATION = 999999992;
    private const string LANGUAGE = 'xxx-XX';

    public function __construct(
        private readonly TaxonomyOfLocation $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly TaxonomyAccess $access,
        private readonly LanguageService $languageService,
        private readonly UrlGeneratorInterface $router,
        private readonly ScopeFolders $scopeFolders,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('masilia_taxonomy_tree', $this->config(...))];
    }

    private function readableScope(string $taxonomy, string $pathString): ?string
    {
        $scope = $this->scopeFolders->scopeOfPath($taxonomy, $pathString);

        return $scope !== null && $this->access->canRead($taxonomy, $scope) ? $scope : null;
    }

    /**
     * @return array<string, mixed>|null the configuration of the tree, or null when the page is not one of a taxonomy the user may read
     */
    public function config(?Location $location, ?Content $content): ?array
    {
        if ($location === null || $content === null) {
            return null;
        }
        $type = $content->getContentType()->identifier;
        $taxonomy = $this->taxonomies->of($type, $location->remoteId);
        if ($taxonomy === null || !$this->access->canRead($taxonomy)) {
            return null;
        }

        $languages = [];
        foreach ($this->languageService->loadLanguages() as $language) {
            if ($language->enabled) {
                $languages[] = ['code' => $language->languageCode, 'name' => $language->name];
            }
        }
        $contentType = $this->configuration->getContentType($taxonomy);

        return [
            'api' => preg_replace('#/root/x$#', '', $this->router->generate(TaxonomyTreeApiController::ROUTE_PREFIX.'root', ['taxonomy' => 'x'])),
            'taxonomy' => $taxonomy,
            // The site of the page (below one of the folders of the sites) when the user may read it, else null (so is it on the folder of
            // the taxonomy): the tree opens on it, or on the first site the user may read.
            'scope' => $this->readableScope($taxonomy, $location->pathString),
            'label' => $this->configuration->getLabel($taxonomy),
            'current' => $this->taxonomies->isEntryType($type) ? $content->id : 0,
            'language' => $content->contentInfo->mainLanguageCode,
            'languages' => $languages,
            'viewUrl' => strtr($this->router->generate('ibexa.content.view', ['contentId' => self::CONTENT, 'locationId' => self::LOCATION]), [(string) self::CONTENT => '__CONTENT__', (string) self::LOCATION => '__LOCATION__']),
            'createUrl' => strtr($this->router->generate('ibexa.content.create_no_draft', ['contentTypeIdentifier' => $contentType, 'language' => self::LANGUAGE, 'parentLocationId' => self::LOCATION]), [self::LANGUAGE => '__LANGUAGE__', (string) self::LOCATION => '__LOCATION__']),
            'contentType' => $contentType,
        ];
    }
}
