<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\AdminUi\Menu\MainMenuBuilder;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Knp\Menu\Factory\ExtensionInterface;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Masilia\Bundle\IbexaTaxonomies\EventListener\MainMenuBuilderListener;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The Taxonomies section of the Content menu: one item per taxonomy the user may read, no empty section, the folder of the only site a user reads. */
final class MainMenuBuilderListenerTest extends TestCase
{
    /**
     * @param list<string>        $readable the `canUser` answers: `tags`, `tags:site_a_group`... that the user may read
     * @param array<string, bool> $missing  the remote ids of folders that do not exist
     */
    private function menu(array $readable, bool $granted = true, array $missing = []): ItemInterface
    {
        $configuration = ConfigurationFactory::with([
            'tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']],
            'categories' => ['label' => 'Categories'],
            'hidden' => ['label' => 'Hidden', 'register_main_menu' => false],
        ]);
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('canUser')->willReturnCallback(static function (string $module, string $function, object $target) use ($readable): bool {
            $key = $target->taxonomy.(isset($target->scope) && $target->scope !== null ? ':'.$target->scope : '');

            return $function === 'read' && \in_array($key, $readable, true);
        });
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationByRemoteId')->willReturnCallback(function (string $remoteId) use ($missing): Location {
            if (isset($missing[$remoteId])) {
                throw new NotFoundException('location', $remoteId);
            }
            // The ids are derived from the remote id: each folder opens its own page.
            $location = $this->createStub(Location::class);
            $location->method('getContentId')->willReturn(crc32($remoteId) % 100000);
            $location->method('getId')->willReturn(crc32($remoteId) % 100000 + 1);

            return $location;
        });
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $work): mixed => $work($repository));
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Taxonomies');

        $factory = new MenuFactory();
        // The routing extension of the menu bundle is not here: keep the parameters of the route where a test can read them.
        $factory->addExtension(new class implements ExtensionInterface {
            public function buildOptions(array $options): array
            {
                $options['extras']['routeParameters'] = $options['routeParameters'] ?? null;

                return $options;
            }

            public function buildItem(ItemInterface $item, array $options): void
            {
            }
        });
        $menu = $factory->createItem('root');
        $menu->addChild(MainMenuBuilder::ITEM_CONTENT);
        $menu->addChild(MainMenuBuilder::ITEM_ADMIN);

        (new MainMenuBuilderListener($checker, $configuration, new TaxonomyAccess($permissions), $locations, $repository, $translator))
            ->onMainMenuBuild(new ConfigureMenuEvent($factory, $menu));

        return $menu;
    }

    public function testTheTaxonomiesAreAGroupOfTheContentMenuInTheOrderOfTheConfiguration(): void
    {
        $menu = $this->menu(['tags', 'categories', 'hidden']);

        $group = $menu->getChild(MainMenuBuilder::ITEM_CONTENT)?->getChild(MainMenuBuilderListener::GROUP);
        self::assertNotNull($group);
        self::assertSame('Taxonomies', $group->getLabel());
        self::assertSame(60, $group->getExtra('orderNumber'));
        self::assertSame(['main__content__masilia_taxonomy_tags', 'main__content__masilia_taxonomy_categories'], array_keys($group->getChildren()), '"hidden" has register_main_menu off');
        self::assertCount(0, $menu->getChild(MainMenuBuilder::ITEM_ADMIN)?->getChildren() ?? [], 'nothing is left in the Admin group');
    }

    public function testThereIsNoSectionWhenNothingIsReadable(): void
    {
        self::assertNull($this->menu([])->getChild(MainMenuBuilder::ITEM_CONTENT)?->getChild(MainMenuBuilderListener::GROUP));
        self::assertNull($this->menu(['tags'], false)->getChild(MainMenuBuilder::ITEM_CONTENT)?->getChild(MainMenuBuilderListener::GROUP), 'no masilia_taxonomy read policy');
    }

    public function testAUserOfOneSiteOpensTheFolderOfThatSite(): void
    {
        $oneSite = $this->menu(['tags', 'tags:site_b_group'])->getChild(MainMenuBuilder::ITEM_CONTENT)?->getChild(MainMenuBuilderListener::GROUP)?->getChild('main__content__masilia_taxonomy_tags');
        $twoSites = $this->menu(['tags', 'tags:site_a_group', 'tags:site_b_group'])->getChild(MainMenuBuilder::ITEM_CONTENT)?->getChild(MainMenuBuilderListener::GROUP)?->getChild('main__content__masilia_taxonomy_tags');

        $siteFolder = crc32('taxonomy_tags_site_b_group_folder') % 100000 + 1;
        $taxonomyFolder = crc32('taxonomy_tags_folder') % 100000 + 1;
        self::assertSame($siteFolder, $oneSite?->getExtra('routeParameters')['locationId'] ?? null);
        self::assertSame($taxonomyFolder, $twoSites?->getExtra('routeParameters')['locationId'] ?? null);
    }

    public function testAFolderThatIsNotCreatedYetHasNoItem(): void
    {
        $menu = $this->menu(['categories'], true, ['taxonomy_categories_folder' => true]);

        self::assertNull($menu->getChild(MainMenuBuilder::ITEM_CONTENT)?->getChild(MainMenuBuilderListener::GROUP));
    }
}
