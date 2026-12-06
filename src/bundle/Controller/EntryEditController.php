<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Where the tree page sends the editor to create or edit an entry: the standard content form of Ibexa (one language at a time,
 * the fields of the content type). The entry is the content: publishing it updates the tree (ContentEventsSubscriber), and
 * EntryFormRedirectSubscriber brings the editor back to the tree.
 *
 * @internal
 */
final class EntryEditController extends Controller
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentService $contentService,
        private readonly LocationService $locationService,
        private readonly LanguageService $languageService,
        private readonly TaxonomyAccess $access,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'manage'));
    }

    private function requireManage(string $taxonomy): void
    {
        if (!$this->access->canManage($taxonomy)) {
            throw new AccessDeniedException(sprintf('You may not change the taxonomy "%s".', $taxonomy));
        }
    }

    /** The create form of the content type of the taxonomy; ?parent= is the entry it goes below. */
    #[Route('/taxonomies/{taxonomy}/new', name: 'masilia.ibexa_taxonomies.entry.new', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function new(Request $request, string $taxonomy): Response
    {
        if (!$this->configuration->hasTaxonomy($taxonomy)) {
            throw new NotFoundHttpException(sprintf('The taxonomy "%s" is not configured.', $taxonomy));
        }
        $this->requireManage($taxonomy);

        $folder = $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy));
        $query = [];
        if ($request->query->getInt('parent') > 0) {
            $query['taxonomyParent'] = $request->query->getInt('parent');
        }

        return new RedirectResponse($this->generateUrl('ibexa.content.create_no_draft', [
            'contentTypeIdentifier' => $this->configuration->getContentType($taxonomy),
            'language' => $request->query->get('language', $this->languageService->getDefaultLanguageCode()),
            'parentLocationId' => $folder->id,
        ] + $query));
    }

    /** The edit form of the content of the entry, in ?language= (the main language by default). */
    #[Route('/taxonomies/entries/{id}/edit', name: 'masilia.ibexa_taxonomies.entry.edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(Request $request, int $id): Response
    {
        try {
            $entry = $this->taxonomies->loadEntry($id);
        } catch (TaxonomyEntryNotFound $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        $this->requireManage($entry->taxonomy);
        if ($entry->contentId === null) {
            throw new NotFoundHttpException(sprintf('The entry "%s" has no content yet (run masilia:taxonomies:create-contents).', $entry->identifier));
        }

        $info = $this->contentService->loadContentInfo($entry->contentId);
        $language = (string) $request->query->get('language', $entry->mainLanguageCode);
        $draft = $this->contentService->createContentDraft($info);

        return new RedirectResponse($this->generateUrl('ibexa.content.draft.edit', [
            'contentId' => $info->id,
            'versionNo' => $draft->versionInfo->versionNo,
            'language' => $language,
            'locationId' => $info->mainLocationId,
        ]));
    }
}
