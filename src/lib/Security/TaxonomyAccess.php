<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Security;

use Ibexa\Contracts\Core\Repository\PermissionResolver;

/**
 * Who may see and change which taxonomy, and which site of it: the masilia_taxonomy policies, with their Taxonomy limitation (a role may be
 * limited to some taxonomies, or to some sites of one). Without a permission resolver (tests, console) everything is allowed.
 *
 * @internal
 */
final readonly class TaxonomyAccess
{
    public function __construct(private ?PermissionResolver $permissions = null)
    {
    }

    /** @param ?string $scope the site (null: the taxonomy as a whole, passed by a role limited to some of its sites) */
    public function canRead(string $taxonomy, ?string $scope = null): bool
    {
        return $this->can('read', $taxonomy, $scope);
    }

    /** @param ?string $scope the site (null: the taxonomy as a whole, passed by a role limited to some of its sites) */
    public function canManage(string $taxonomy, ?string $scope = null): bool
    {
        return $this->can('manage', $taxonomy, $scope);
    }

    private function can(string $function, string $taxonomy, ?string $scope): bool
    {
        return $this->permissions === null || $this->permissions->canUser('masilia_taxonomy', $function, new TaxonomyTarget($taxonomy, $scope));
    }
}
