<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\AdminUi\Tab\Event\TabEvents;
use Ibexa\AdminUi\Tab\Event\TabGroupEvent;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Masilia\IbexaTaxonomies\View\TaxonomyOfLocation;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The view of an entry has no Locations, Relations or Versions tab: an entry has one place (its position in the tree is its parent), no
 * relations and no reason to browse versions: the tabs only offer what the guards of the taxonomy refuse (a second location) or what
 * is of no use to an editor of tags. The Content tab (the contents that use the entry) takes their place.
 *
 * @internal
 */
final readonly class HideEntryTabsSubscriber implements EventSubscriberInterface
{
    /** The tabs left out, by their identifier in the `location-view` group. */
    public const array HIDDEN = ['locations', 'relations', 'versions'];

    private const string GROUP = 'location-view';

    public function __construct(private TaxonomyOfLocation $taxonomies)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [TabEvents::TAB_GROUP_PRE_RENDER => ['onTabGroupPreRender', -10]];
    }

    public function onTabGroupPreRender(TabGroupEvent $event): void
    {
        $group = $event->getData();
        $content = $event->getParameters()['content'] ?? null;
        if ($group->getIdentifier() !== self::GROUP || !$content instanceof Content || !$this->taxonomies->isEntryType($content->getContentType()->identifier)) {
            return;
        }

        foreach (self::HIDDEN as $identifier) {
            if (isset($group->getTabs()[$identifier])) {
                $group->removeTab($identifier);
            }
        }
    }
}
