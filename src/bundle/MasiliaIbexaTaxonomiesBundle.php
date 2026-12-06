<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies;

use Masilia\Bundle\IbexaTaxonomies\Security\TaxonomiesPolicyProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/** Taxonomies: entries in their own tree, and the field types that assign them to content. */
final class MasiliaIbexaTaxonomiesBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // The "masilia_taxonomy" permissions: who may see the entries, manage them, give them to contents.
        /** @var \Ibexa\Bundle\Core\DependencyInjection\IbexaCoreExtension $core */
        $core = $container->getExtension('ibexa');
        $core->addPolicyProvider(new TaxonomiesPolicyProvider());
    }
}
