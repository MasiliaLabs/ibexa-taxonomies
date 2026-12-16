<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\AdminUi\Menu\MainMenuBuilder;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A "Taxonomies" section in the Content menu of the Ibexa sidebar (a group like "Settings"), with one item per taxonomy that the user may
 * read: what a user sees is decided by the policies, not by the admin siteaccess. An item opens the folder of the taxonomy in the standard
 * location view, which has the taxonomy tree on its left (see location_view.html.twig); for a user who may read the entries of one site only,
 * it opens the folder of that site.
 *
 * @internal
 */
final readonly class MainMenuBuilderListener implements EventSubscriberInterface
{
    public const string GROUP = 'main__content__group_taxonomies';

    /** After Media (35), before the Settings group of Ibexa (75). */
    private const int GROUP_ORDER = 60;

    public function __construct(
        private AuthorizationCheckerInterface $authorization,
        private TaxonomyConfigurationInterface $configuration,
        private TaxonomyAccess $access,
        private LocationService $locationService,
        private Repository $repository,
        private TranslatorInterface $translator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConfigureMenuEvent::MAIN_MENU => 'onMainMenuBuild'];
    }

    public function onMainMenuBuild(ConfigureMenuEvent $event): void
    {
        $content = $event->getMenu()->getChild(MainMenuBuilder::ITEM_CONTENT);
        if (!$content instanceof ItemInterface || !$this->authorization->isGranted(new Attribute('masilia_taxonomy', 'read'))) {
            return;
        }

        $folders = [];
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            if (!$this->configuration->isInMainMenu($taxonomy) || !$this->access->canRead($taxonomy)) {
                continue;
            }
            $folder = $this->folderOf($taxonomy);
            if ($folder !== null) {
                $folders[$taxonomy] = $folder;
            }
        }
        if ($folders === []) {
            return; // Nothing to open (or nothing the user may read): no empty section.
        }

        $group = $content->addChild(self::GROUP, ['extras' => ['orderNumber' => self::GROUP_ORDER, 'translation_domain' => false]])
            ->setLabel($this->translator->trans('menu.taxonomies', [], 'masilia_ibexa_taxonomies'));
        $order = 10;
        foreach ($folders as $taxonomy => $folder) {
            $group->addChild('main__content__masilia_taxonomy_'.$taxonomy, ['route' => 'ibexa.content.view', 'routeParameters' => ['contentId' => $folder->getContentId(), 'locationId' => $folder->getId()]])
                ->setLabel($this->configuration->getLabel($taxonomy))
                ->setExtra('translation_domain', false)
                ->setExtra('icon', 'assign-tag')
                ->setExtra('orderNumber', $order++);
        }
    }

    /** The folder an item opens: the folder of the only site the user may read in the taxonomy, else the folder of the taxonomy. */
    private function folderOf(string $taxonomy): ?Location
    {
        $readable = array_values(array_filter(
            $this->configuration->getScopes($taxonomy),
            fn (string $scope): bool => $this->access->canRead($taxonomy, $scope),
        ));
        if (\count($readable) === 1) {
            $folder = $this->load($this->configuration->getScopeFolderRemoteId($taxonomy, $readable[0]));
            if ($folder !== null) {
                return $folder;
            }
        }

        // The folder is not created yet (the migrations did not run): nothing to open.
        return $this->load($this->configuration->getParentLocationRemoteId($taxonomy));
    }

    private function load(string $remoteId): ?Location
    {
        try {
            return $this->repository->sudo(fn (): Location => $this->locationService->loadLocationByRemoteId($remoteId));
        } catch (NotFoundException) {
            return null;
        }
    }
}
