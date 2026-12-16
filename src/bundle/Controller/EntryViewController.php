<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Pagination\Pagerfanta\ContentSearchAdapter;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomySubtree;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Pagerfanta\Pagerfanta;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * The page of an entry on the sites (route masilia.ibexa_taxonomies.landing.<taxonomy>, see LandingRouteLoader): the entry, its path and
 * its children, and the contents that have it or one below it, newest first, paginated. Drawn by @ibexadesign/taxonomy/entry.html.twig:
 * a design overrides that template. A taxonomy the siteaccess does not use is a 404: for a taxonomy with entries per site, one whose scopes
 * do not include the site of the siteaccess; for the others, one that `siteaccess_taxonomies` leaves out.
 *
 * @internal
 */
final class EntryViewController extends AbstractController
{
    /** @param array<string, array{path_prefix: string, per_page: int}> $landing */
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly SearchService $searchService,
        private readonly ContentService $contentService,
        private readonly ConfigResolverInterface $configResolver,
        private readonly ScopeResolverInterface $scopes,
        #[Autowire(param: 'masilia_ibexa_taxonomies.landing')]
        private readonly array $landing,
    ) {
    }

    public function __invoke(Request $request, string $taxonomy, string $identifier): Response
    {
        $usedHere = $this->configuration->isScoped($taxonomy)
            ? $this->scopes->currentScope($taxonomy) !== null
            : \in_array($taxonomy, $this->configuration->getSiteTaxonomies(), true);
        if (!isset($this->landing[$taxonomy]) || !$usedHere) {
            throw new NotFoundHttpException(sprintf('The taxonomy "%s" has no page on this site.', $taxonomy));
        }
        try {
            $entry = $this->taxonomies->loadEntryByIdentifier($taxonomy, $identifier);
        } catch (TaxonomyEntryNotFound $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        /** @var list<string> $languages */
        $languages = $this->configResolver->getParameter('languages');

        $query = new Query();
        // The contents of the entries themselves are not listed: they carry the entry above them in their parent field.
        $entryTypes = array_map($this->configuration->getContentType(...), $this->configuration->getTaxonomies());
        $query->filter = new Criterion\LogicalAnd([
            new TaxonomySubtree($entry->id),
            new Criterion\Visibility(Criterion\Visibility::VISIBLE),
            new Criterion\LogicalNot(new Criterion\ContentTypeIdentifier($entryTypes)),
        ]);
        $query->sortClauses = [new SortClause\DatePublished(Query::SORT_DESC)];

        $pager = new Pagerfanta(new ContentSearchAdapter($query, $this->searchService, ['languages' => $languages]));
        $pager->setMaxPerPage($this->landing[$taxonomy]['per_page']);
        $pager->setCurrentPage(max(1, min($request->query->getInt('page', 1), $pager->getNbPages())));

        // The content of the entry: the template draws its fields with ibexa_render_field.
        $content = null;
        try {
            $content = $this->contentService->loadContent($entry->id, $languages);
        } catch (Throwable) {
            // Not readable on this site: the page uses the values the entry has.
        }

        $image = null;
        if ($entry->imageContentId !== null) {
            try {
                $image = $this->contentService->loadContent($entry->imageContentId);
            } catch (Throwable) {
                // The image content is gone: the page shows without it.
            }
        }

        $language = null;
        foreach ($languages as $code) {
            if (isset($entry->names[$code])) {
                $language = $code;
                break;
            }
        }

        return $this->render('@ibexadesign/taxonomy/entry.html.twig', [
            'entry' => $entry,
            'content' => $content,
            'language' => $language,
            'name' => $entry->getName($language),
            'description' => $entry->getDescription($language),
            'image' => $image,
            'ancestors' => $this->taxonomies->loadEntries($entry->path),
            'children' => $this->taxonomies->loadChildren($entry),
            'pager' => $pager,
        ]);
    }
}
