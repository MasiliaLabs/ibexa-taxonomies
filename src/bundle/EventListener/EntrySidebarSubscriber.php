<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\AdminUi\Menu\ContentCreateRightSidebarBuilder;
use Ibexa\AdminUi\Menu\ContentEditRightSidebarBuilder;
use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The create and edit forms of an entry only offer Publish and Cancel: a draft or a preview of an entry means nothing, and the
 * tree page is where the entry is shown (as in Ibexa's own taxonomy).
 *
 * @internal
 */
final class EntrySidebarSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ConfigureMenuEvent::CONTENT_EDIT_SIDEBAR_RIGHT => ['onEdit', -10],
            ConfigureMenuEvent::CONTENT_CREATE_SIDEBAR_RIGHT => ['onCreate', -10],
        ];
    }

    public function onEdit(ConfigureMenuEvent $event): void
    {
        $this->keep($event, [ContentEditRightSidebarBuilder::ITEM__PUBLISH, ContentEditRightSidebarBuilder::ITEM__CANCEL]);
    }

    public function onCreate(ConfigureMenuEvent $event): void
    {
        $this->keep($event, [ContentCreateRightSidebarBuilder::ITEM__PUBLISH, ContentCreateRightSidebarBuilder::ITEM__CANCEL]);
    }

    /** @param list<string> $allowed */
    private function keep(ConfigureMenuEvent $event, array $allowed): void
    {
        $type = $event->getOptions()['content_type'] ?? null;
        if (!$type instanceof ContentType || $this->configuration->getTaxonomyOfContentType($type->identifier) === null) {
            return;
        }

        foreach ($event->getMenu()->getChildren() as $child) {
            if (!\in_array($child->getName(), $allowed, true)) {
                $event->getMenu()->removeChild($child);
            }
        }
    }
}
