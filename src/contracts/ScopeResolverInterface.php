<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies;

/** The scope (the site) whose entries the current request or command works with. */
interface ScopeResolverInterface
{
    /**
     * The scope of the current siteaccess for a taxonomy: the site group that is one of the scopes of the taxonomy, or null when the
     * taxonomy is global or the siteaccess belongs to no site of it (the shared admin: every scope the user may read).
     */
    public function currentScope(string $taxonomy): ?string;
}
