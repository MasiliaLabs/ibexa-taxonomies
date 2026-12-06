<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\View;

use Ibexa\Core\MVC\Symfony\Matcher\ViewMatcherInterface;
use Ibexa\Core\MVC\Symfony\View\ContentValueView;
use Ibexa\Core\MVC\Symfony\View\View;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * Matches the view of a content whose type is the content type of a taxonomy (the content of an entry).
 *
 * @internal
 */
final class IsEntryContentMatcher implements ViewMatcherInterface
{
    private bool $value = true;

    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
    }

    public function match(View $view): bool
    {
        if (!$view instanceof ContentValueView) {
            return false;
        }

        return ($this->configuration->getTaxonomyOfContentType($view->getContent()->getContentType()->identifier) !== null) === $this->value;
    }

    public function setMatchingConfig($matchingConfig): void
    {
        $this->value = (bool) $matchingConfig;
    }
}
