<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * One item per taxonomy under the Admin group of the Ibexa sidebar, for those who may see the taxonomies.
 *
 * @internal
 */
final readonly class MainMenuBuilderListener implements EventSubscriberInterface
{
    public function __construct(
        private AuthorizationCheckerInterface $authorization,
        private TaxonomyConfigurationInterface $configuration,
        private TaxonomyAccess $access,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConfigureMenuEvent::MAIN_MENU => 'onMainMenuBuild'];
    }

    public function onMainMenuBuild(ConfigureMenuEvent $event): void
    {
        $admin = $event->getMenu()->getChild('main__admin');
        if (!$admin instanceof ItemInterface || !$this->authorization->isGranted(new Attribute('masilia_taxonomy', 'read'))) {
            return;
        }

        $order = 160;
        foreach ($this->configuration->getSiteTaxonomies() as $taxonomy) {
            if (!$this->access->canRead($taxonomy)) {
                continue;
            }
            $admin->addChild('main__admin__masilia_taxonomy_'.$taxonomy, ['route' => 'masilia.ibexa_taxonomies.tree', 'routeParameters' => ['taxonomy' => $taxonomy]])
                ->setLabel($this->configuration->getLabel($taxonomy))
                ->setExtra('translation_domain', false)
                ->setExtra('icon', 'assign-tag')
                ->setExtra('orderNumber', $order++);
        }
    }
}
