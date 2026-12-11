<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteTranslationEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\HideContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\RevealContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\UpdateContentMetadataEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\CreateLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\DeleteLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\HideLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\MoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\SwapLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\UnhideLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\UpdateLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\RecoverEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\TrashEvent;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Whatever changes an entry content (a new version, a rename of a translation, a move, a priority, hide and reveal, delete, trash)
 * purges what the reader kept of its taxonomy, so the next read sees the change at once. A new version (a rename, a new identifier) or a
 * move also changes what the search index holds for the contents that use the entry or what is below it (the names, the ancestors): they
 * are handed to the background indexer.
 *
 * @internal
 */
final class EntryTreeCacheSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly EntryReader $reader,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentTypeService $contentTypeService,
        private readonly Repository $repository,
        private readonly EntryReindexer $reindexer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PublishVersionEvent::class => 'onPublish',
            UpdateContentMetadataEvent::class => 'onContent',
            DeleteTranslationEvent::class => 'onContent',
            HideContentEvent::class => 'onContent',
            RevealContentEvent::class => 'onContent',
            DeleteContentEvent::class => 'onContent',
            CreateLocationEvent::class => 'onContent',
            MoveSubtreeEvent::class => 'onLocation',
            UpdateLocationEvent::class => 'onLocation',
            HideLocationEvent::class => 'onLocation',
            UnhideLocationEvent::class => 'onLocation',
            DeleteLocationEvent::class => 'onLocation',
            TrashEvent::class => 'onLocation',
            RecoverEvent::class => 'onRecover',
            SwapLocationEvent::class => 'onSwap',
        ];
    }

    public function onPublish(PublishVersionEvent $event): void
    {
        $info = $event->getContent()->contentInfo;
        $this->purgeOf($info);
        $this->reindexUsersOf($info);
    }

    public function onContent(DeleteContentEvent|DeleteTranslationEvent|HideContentEvent|RevealContentEvent|UpdateContentMetadataEvent|CreateLocationEvent $event): void
    {
        $this->purgeOf($event->getContentInfo());
    }

    public function onLocation(MoveSubtreeEvent|UpdateLocationEvent|HideLocationEvent|UnhideLocationEvent|DeleteLocationEvent|TrashEvent $event): void
    {
        $info = $event->getLocation()->getContentInfo();
        $this->purgeOf($info);
        if ($event instanceof MoveSubtreeEvent) {
            $this->reindexUsersOf($info);
        }
    }

    public function onRecover(RecoverEvent $event): void
    {
        $this->purgeOf($event->getLocation()->getContentInfo());
    }

    public function onSwap(SwapLocationEvent $event): void
    {
        $this->purgeOf($event->getLocation1()->getContentInfo());
        $this->purgeOf($event->getLocation2()->getContentInfo());
    }

    private function purgeOf(ContentInfo $info): ?string
    {
        try {
            $identifier = $this->repository->sudo(fn (): string => $this->contentTypeService->loadContentType($info->contentTypeId)->identifier);
        } catch (NotFoundException) {
            return null;
        }
        $taxonomy = $this->configuration->getTaxonomyOfContentType($identifier);
        if ($taxonomy !== null) {
            $this->reader->purge($taxonomy);
        }

        return $taxonomy;
    }

    /** The contents that use the entry, or an entry below it (run after the purge: the reader sees the entry as it is now). */
    private function reindexUsersOf(ContentInfo $info): void
    {
        $entry = $this->reader->find($info->id);
        if ($entry !== null) {
            $this->reindexer->reindexUsersOf($this->reader->subtreeIds($entry));
        }
    }
}
