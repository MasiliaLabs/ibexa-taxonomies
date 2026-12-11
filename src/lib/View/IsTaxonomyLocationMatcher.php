<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\View;

use Ibexa\Core\MVC\Symfony\Matcher\ViewMatcherInterface;
use Ibexa\Core\MVC\Symfony\View\ContentValueView;
use Ibexa\Core\MVC\Symfony\View\LocationValueView;
use Ibexa\Core\MVC\Symfony\View\View;

/**
 * Matches the admin view of the folder of a taxonomy or of one of its entries: the page that has the taxonomy tree on its left.
 *
 * @internal
 */
final class IsTaxonomyLocationMatcher implements ViewMatcherInterface
{
    private bool $value = true;

    public function __construct(private readonly TaxonomyOfLocation $taxonomies)
    {
    }

    public function match(View $view): bool
    {
        if (!$view instanceof ContentValueView) {
            return false;
        }

        $location = $view instanceof LocationValueView ? $view->getLocation() : null;
        $taxonomy = $this->taxonomies->of($view->getContent()->getContentType()->identifier, $location?->remoteId);

        return ($taxonomy !== null) === $this->value;
    }

    public function setMatchingConfig($matchingConfig): void
    {
        $this->value = (bool) $matchingConfig;
    }
}
