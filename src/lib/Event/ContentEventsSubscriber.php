<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\Events\Content\BeforeDeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforePublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteTranslationEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\UpdateContentMetadataEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\BeforeTrashEvent;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Core\Base\Exceptions\BadStateException;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The contents of the entries and the tree: a publish makes or updates the row, a delete removes it (and the contents below), a trash is refused
 * (the tree deletes).
 *
 * @internal
 */
final class ContentEventsSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ContentSynchronizer $synchronizer,
        private readonly ContentService $contentService,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            BeforePublishVersionEvent::class => 'onBeforePublish',
            PublishVersionEvent::class => 'onPublish',
            UpdateContentMetadataEvent::class => 'onMetadataUpdate',
            DeleteTranslationEvent::class => 'onTranslationDelete',
            BeforeDeleteContentEvent::class => 'onBeforeDelete',
            DeleteContentEvent::class => 'onDelete',
            BeforeTrashEvent::class => 'onBeforeTrash',
        ];
    }

    public function onBeforePublish(BeforePublishVersionEvent $event): void
    {
        try {
            // The event only carries the version: the draft is loaded to read its fields.
            $this->synchronizer->assertPublishable($this->contentService->loadContentByVersionInfo($event->getVersionInfo()));
        } catch (InvalidTaxonomyEntry $e) {
            throw new InvalidArgumentException('content', $e->getMessage(), $e);
        }
    }

    public function onPublish(PublishVersionEvent $event): void
    {
        $this->synchronizer->synchronize($event->getContent());
    }

    public function onMetadataUpdate(UpdateContentMetadataEvent $event): void
    {
        $this->synchronizer->synchronize($event->getContent());
    }

    public function onTranslationDelete(DeleteTranslationEvent $event): void
    {
        // The content is loaded again: the event only carries its info.
        $this->synchronizer->synchronize($this->contentService->loadContent($event->getContentInfo()->id));
    }

    public function onBeforeDelete(BeforeDeleteContentEvent $event): void
    {
        $this->synchronizer->deleteDescendantContents($event->getContentInfo());
    }

    public function onDelete(DeleteContentEvent $event): void
    {
        $this->synchronizer->removeEntryOfContent($event->getContentInfo());
    }

    public function onBeforeTrash(BeforeTrashEvent $event): void
    {
        if ($this->synchronizer->isEntryContent($event->getLocation()->getContentInfo())) {
            throw new BadStateException('location', 'The content of a taxonomy entry cannot be sent to the trash: delete the entry from the taxonomy tree.');
        }
    }
}
