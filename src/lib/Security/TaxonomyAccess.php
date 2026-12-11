<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Security;

use Ibexa\Contracts\Core\Repository\PermissionResolver;

/**
 * Who may see and change which taxonomy: the masilia_taxonomy policies, with their Taxonomy limitation (a role may be limited to some
 * taxonomies). Without a permission resolver (tests, console) everything is allowed.
 *
 * @internal
 */
final readonly class TaxonomyAccess
{
    public function __construct(private ?PermissionResolver $permissions = null)
    {
    }

    public function canRead(string $taxonomy): bool
    {
        return $this->can('read', $taxonomy);
    }

    public function canManage(string $taxonomy): bool
    {
        return $this->can('manage', $taxonomy);
    }

    private function can(string $function, string $taxonomy): bool
    {
        return $this->permissions === null || $this->permissions->canUser('masilia_taxonomy', $function, new TaxonomyTarget($taxonomy));
    }
}
