<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * One item per taxonomy under the Admin group of the Ibexa sidebar, for those who may see the taxonomies. It opens the folder of the
 * taxonomy in the standard location view, which has the taxonomy tree on its left (see location_view.html.twig).
 *
 * @internal
 */
final readonly class MainMenuBuilderListener implements EventSubscriberInterface
{
    public function __construct(
        private AuthorizationCheckerInterface $authorization,
        private TaxonomyConfigurationInterface $configuration,
        private TaxonomyAccess $access,
        private LocationService $locationService,
        private Repository $repository,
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
            if (!$this->configuration->isInMainMenu($taxonomy) || !$this->access->canRead($taxonomy)) {
                continue;
            }
            try {
                $folder = $this->repository->sudo(fn (): \Ibexa\Contracts\Core\Repository\Values\Content\Location => $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy)));
            } catch (NotFoundException) {
                continue; // The folder is not created yet (the migrations did not run): nothing to open.
            }
            $admin->addChild('main__admin__masilia_taxonomy_'.$taxonomy, ['route' => 'ibexa.content.view', 'routeParameters' => ['contentId' => $folder->contentId, 'locationId' => $folder->id]])
                ->setLabel($this->configuration->getLabel($taxonomy))
                ->setExtra('translation_domain', false)
                ->setExtra('icon', 'assign-tag')
                ->setExtra('orderNumber', $order++);
        }
    }
}
