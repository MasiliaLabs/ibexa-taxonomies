<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\HttpFoundation\Response;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The page of a taxonomy in the admin: a shell that loads a React application, which reads and writes through the JSON API
 * (see TaxonomiesApiController). Seen with masilia_taxonomy/read.
 *
 * @internal
 */
final class TaxonomiesController extends Controller
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration, private readonly TaxonomyAccess $access)
    {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'read'));
    }

    #[Route('/taxonomies/{taxonomy}', name: 'masilia.ibexa_taxonomies.tree', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function tree(string $taxonomy): Response
    {
        if (!$this->configuration->hasTaxonomy($taxonomy)) {
            throw new NotFoundHttpException(sprintf('The taxonomy "%s" is not configured.', $taxonomy));
        }
        if (!$this->access->canRead($taxonomy)) {
            throw new AccessDeniedException(sprintf('You may not see the taxonomy "%s".', $taxonomy));
        }

        return $this->render('@ibexadesign/taxonomies/tree.html.twig', [
            'taxonomy' => $taxonomy,
            'label' => $this->configuration->getLabel($taxonomy),
        ]);
    }
}
