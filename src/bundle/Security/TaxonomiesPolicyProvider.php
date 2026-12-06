<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Security;

use Ibexa\Bundle\Core\DependencyInjection\Security\PolicyProvider\YamlPolicyProvider;

/**
 * Who may see, manage and assign the taxonomy entries, as Ibexa policies of the module "masilia_taxonomy": given by role in the admin.
 *
 * @internal
 */
final class TaxonomiesPolicyProvider extends YamlPolicyProvider
{
    /** @return list<string> */
    protected function getFiles(): array
    {
        return [__DIR__.'/../Resources/config/policies.yaml'];
    }
}
