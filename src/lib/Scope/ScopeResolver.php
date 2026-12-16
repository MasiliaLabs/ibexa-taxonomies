<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Scope;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaSites\CurrentSite;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * The scope of the current siteaccess, for a front: the site of masilia/ibexa-sites when it is installed, then the siteaccess and its
 * groups. An admin siteaccess has none: there the site comes from what the user may read (or from the content), as in Ibexa's own taxonomy,
 * where what a user sees is decided by the policies and not by the admin host that was opened.
 *
 * @internal
 */
final readonly class ScopeResolver implements ScopeResolverInterface
{
    public function __construct(
        private TaxonomyConfigurationInterface $configuration,
        private SiteAccessServiceInterface $siteAccessService,
        private ?CurrentSite $currentSite = null,
        private string $adminGroup = 'admin_group',
    ) {
    }

    public function currentScope(string $taxonomy): ?string
    {
        $scopes = $this->configuration->getScopes($taxonomy);
        if ($scopes === []) {
            return null;
        }

        $siteAccess = $this->siteAccessService->getCurrent();
        if ($siteAccess === null) {
            return null;
        }
        $groups = array_map(strval(...), $siteAccess->groups);
        if (\in_array($this->adminGroup, $groups, true)) {
            return null;
        }

        $site = $this->currentSite?->site()?->identifier;
        if ($site !== null && \in_array($site, $scopes, true)) {
            return $site;
        }
        foreach ([$siteAccess->name, ...$groups] as $name) {
            if (\in_array($name, $scopes, true)) {
                return $name;
            }
        }

        return null;
    }
}
