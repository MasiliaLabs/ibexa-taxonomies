<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\View\ContentView;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The admin view of the content of an entry (in the content browser, or a link to it) is the tree page of its taxonomy: the entry is
 * edited from there, with the standard content form.
 *
 * @internal
 */
final class EntryRedirectController extends Controller
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
    }

    public function locationViewAction(ContentView $view): RedirectResponse
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($view->getContent()->getContentType()->identifier);

        return new RedirectResponse($this->generateUrl('masilia.ibexa_taxonomies.tree', ['taxonomy' => (string) $taxonomy]));
    }
}
