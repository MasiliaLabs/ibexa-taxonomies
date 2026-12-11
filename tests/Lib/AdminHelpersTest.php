<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\AdminUi\Form\Type\Event\ContentCreateContentTypeChoiceLoaderEvent;
use Ibexa\AdminUi\Menu\ContentCreateRightSidebarBuilder;
use Ibexa\AdminUi\Menu\ContentEditRightSidebarBuilder;
use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\AdminUi\UniversalDiscovery\Event\ConfigResolveEvent;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Aggregation;
use Ibexa\Core\MVC\Symfony\View\ContentValueView;
use Ibexa\Core\MVC\Symfony\View\LocationValueView;
use Ibexa\Core\MVC\Symfony\View\View;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Knp\Menu\MenuFactory;
use Masilia\Bundle\IbexaTaxonomies\EventListener\EntrySidebarSubscriber;
use Masilia\Bundle\IbexaTaxonomies\EventListener\HideEntryTypesSubscriber;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Search\Solr\TaxonomyEntryKeyMapper;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Masilia\IbexaTaxonomies\View\IsTaxonomyLocationMatcher;
use Masilia\IbexaTaxonomies\View\TaxonomyOfLocation;
use PHPUnit\Framework\TestCase;

/** The small classes that take part in the admin and in the search without any logic of their own worth a file each. */
final class AdminHelpersTest extends TestCase
{
    private function type(string $identifier): ContentType
    {
        return new ContentType(['identifier' => $identifier]);
    }

    public function testAccessAsksThePolicyWithTheTaxonomyAsTarget(): void
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $target): bool => $module === 'masilia_taxonomy' && $function === 'manage' && $target instanceof TaxonomyTarget && $target->taxonomy === 'tags');
        $access = new TaxonomyAccess($permissions);

        self::assertTrue($access->canManage('tags'));
        self::assertFalse($access->canManage('categories'));
        self::assertFalse($access->canRead('tags'), 'read is another function');
        self::assertTrue((new TaxonomyAccess())->canManage('anything'), 'without a resolver (console, tests) everything is allowed');
    }

    public function testTheMatcherMatchesTheFolderOfATaxonomyAndItsEntriesOnly(): void
    {
        $matcher = new IsTaxonomyLocationMatcher(new TaxonomyOfLocation(ConfigurationFactory::tags()));
        $view = function (string $type, string $remoteId): View {
            $view = $this->createMockForIntersectionOfInterfaces([View::class, ContentValueView::class, LocationValueView::class]);
            $view->method('getContent')->willReturn(new Content(['contentType' => $this->type($type)]));
            $view->method('getLocation')->willReturn(new Location(['remoteId' => $remoteId]));

            return $view;
        };
        $entry = $view('taxonomy_entry_tags', 'any');
        $folder = $view('folder', 'taxonomy_tags_folder');
        $article = $view('article', 'article-1');

        self::assertTrue($matcher->match($entry));
        self::assertTrue($matcher->match($folder));
        self::assertFalse($matcher->match($article));
        self::assertFalse($matcher->match($this->createStub(View::class)), 'a view of something else than a content');

        $matcher->setMatchingConfig(false);
        self::assertFalse($matcher->match($entry));
        self::assertTrue($matcher->match($article));
    }

    public function testTheKeyMapperGivesTheEntriesInTheOrderOfTheKeys(): void
    {
        $entry = static fn (int $id): TaxonomyEntry => new TaxonomyEntry($id, 'tags', 'e'.$id, ['eng-GB' => 'E'], 'eng-GB', null, 1);
        $taxonomies = $this->createMock(TaxonomyServiceInterface::class);
        $taxonomies->expects(self::once())->method('loadEntries')->with([7, 5, 9])->willReturn([5 => $entry(5), 7 => $entry(7)]);

        $mapped = (new TaxonomyEntryKeyMapper($taxonomies))->map($this->createStub(Aggregation::class), [], ['7', '5', '9']);

        self::assertSame(['7', '5'], array_map('strval', array_keys($mapped)), 'an id that is no entry is left out');
        self::assertSame(7, $mapped['7']->id);
    }

    public function testTheCreateListLeavesOutTheTypesOfTheEntries(): void
    {
        $event = new ContentCreateContentTypeChoiceLoaderEvent(['Content' => [$this->type('article'), $this->type('taxonomy_entry_tags')], 'Taxonomy' => [$this->type('taxonomy_entry_tags')]], null);

        (new HideEntryTypesSubscriber(ConfigurationFactory::tags(), $this->createStub(ContentTypeService::class), new \Symfony\Component\HttpFoundation\RequestStack()))->hideInList($event);

        $groups = $event->getContentTypeGroups();
        self::assertSame(['article'], array_values(array_map(static fn (ContentType $t): string => $t->identifier, $groups['Content'])));
        self::assertSame([], array_values($groups['Taxonomy']));
    }

    public function testUnderATaxonomyTheCreateListOffersTheEntryTypeOnly(): void
    {
        $groups = ['Content' => [$this->type('article'), $this->type('taxonomy_entry_tags')], 'Taxonomy' => [$this->type('taxonomy_entry_tags'), $this->type('taxonomy_entry_categories')]];
        $entryLocation = new \Ibexa\Core\Repository\Values\Content\Location(['remoteId' => 'a-tag', 'contentInfo' => new \Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo(['contentTypeId' => 7])]);
        $folder = new \Ibexa\Core\Repository\Values\Content\Location(['remoteId' => 'taxonomy_tags_folder']);
        $types = $this->createMock(ContentTypeService::class);
        $types->method('loadContentType')->with(7)->willReturn($this->type('taxonomy_entry_tags'));

        foreach ([$folder, $entryLocation] as $target) {
            $event = new ContentCreateContentTypeChoiceLoaderEvent($groups, $target);
            (new HideEntryTypesSubscriber(ConfigurationFactory::tags(), $types, new \Symfony\Component\HttpFoundation\RequestStack()))->hideInList($event);

            $offered = $event->getContentTypeGroups();
            self::assertSame(['taxonomy_entry_tags'], array_values(array_map(static fn (ContentType $t): string => $t->identifier, $offered['Content'])), 'article and the other taxonomy are not offered');
            self::assertSame(['taxonomy_entry_tags'], array_values(array_map(static fn (ContentType $t): string => $t->identifier, $offered['Taxonomy'])), 'only the type of the taxonomy');
        }
    }

    public function testTheCreateListIsNotFilteredWhenTheFormIsSubmitted(): void
    {
        $requests = new \Symfony\Component\HttpFoundation\RequestStack();
        $requests->push(\Symfony\Component\HttpFoundation\Request::create('/content/create', 'POST'));
        // On the POST Ibexa builds the form without the target location: the type that was offered must still be a valid choice.
        $event = new ContentCreateContentTypeChoiceLoaderEvent(['Taxonomy' => [$this->type('taxonomy_entry_tags')]], null);

        (new HideEntryTypesSubscriber(ConfigurationFactory::tags(), $this->createStub(ContentTypeService::class), $requests))->hideInList($event);

        self::assertCount(1, $event->getContentTypeGroups()['Taxonomy']);
    }

    public function testTheUdwCreateConfigOnlyAllowsOtherTypes(): void
    {
        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentTypeGroups')->willReturn([new \Ibexa\Core\Repository\Values\ContentType\ContentTypeGroup(['identifier' => 'g'])]);
        $types->method('loadContentTypes')->willReturn([$this->type('article'), $this->type('taxonomy_entry_tags'), $this->type('page')]);
        $subscriber = new HideEntryTypesSubscriber(ConfigurationFactory::tags(), $types, new \Symfony\Component\HttpFoundation\RequestStack());

        $create = new ConfigResolveEvent();
        $create->setConfigName('create');
        $subscriber->hideInUdw($create);
        self::assertSame(['article', 'page'], $create->getConfig()['allowed_content_types']);

        $create = new ConfigResolveEvent();
        $create->setConfigName('create');
        $create->setConfig(['allowed_content_types' => ['page', 'taxonomy_entry_tags']]);
        $subscriber->hideInUdw($create);
        self::assertSame(['page'], $create->getConfig()['allowed_content_types']);

        $browse = new ConfigResolveEvent();
        $browse->setConfigName('single');
        $subscriber->hideInUdw($browse);
        self::assertArrayNotHasKey('allowed_content_types', $browse->getConfig());
    }

    public function testTheFormOfAnEntryOnlyKeepsPublishAndCancel(): void
    {
        $factory = new MenuFactory();
        $build = function () use ($factory): \Knp\Menu\ItemInterface {
            $menu = $factory->createItem('root');
            foreach ([ContentEditRightSidebarBuilder::ITEM__PUBLISH, ContentEditRightSidebarBuilder::ITEM__CANCEL, ContentEditRightSidebarBuilder::ITEM__SAVE_DRAFT, ContentEditRightSidebarBuilder::ITEM__PREVIEW] as $name) {
                $menu->addChild($name);
            }

            return $menu;
        };
        $subscriber = new EntrySidebarSubscriber(ConfigurationFactory::tags());

        $entry = $build();
        $subscriber->onEdit(new ConfigureMenuEvent($factory, $entry, ['content_type' => $this->type('taxonomy_entry_tags')]));
        self::assertSame([ContentEditRightSidebarBuilder::ITEM__PUBLISH, ContentEditRightSidebarBuilder::ITEM__CANCEL], array_keys($entry->getChildren()));

        $article = $build();
        $subscriber->onEdit(new ConfigureMenuEvent($factory, $article, ['content_type' => $this->type('article')]));
        self::assertCount(4, $article->getChildren(), 'another content type keeps its buttons');

        $create = $factory->createItem('root');
        $create->addChild(ContentCreateRightSidebarBuilder::ITEM__PUBLISH);
        $create->addChild(ContentCreateRightSidebarBuilder::ITEM__SAVE_DRAFT);
        $subscriber->onCreate(new ConfigureMenuEvent($factory, $create, ['content_type' => $this->type('taxonomy_entry_tags')]));
        self::assertSame([ContentCreateRightSidebarBuilder::ITEM__PUBLISH], array_keys($create->getChildren()));
    }
}
