<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforeCopyContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforeCreateContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforeDeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforePublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\BeforeCopySubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\BeforeCreateLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\BeforeMoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\BeforeTrashEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\TrashEvent;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Core\Base\Exceptions\BadStateException;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * What the content tree does to the contents of the entries. The tree is the taxonomy, so what would break it is refused: creating an
 * entry outside the folder of its taxonomy, a copy, a second location, a move out of the folder of the taxonomy, a publish with a missing or taken identifier. And what an entry leaves
 * behind goes with it: deleting or trashing its content removes the assignments of the entry and of everything below it (a restore
 * from the trash brings the entries back without them).
 *
 * @internal
 */
final class ContentEventsSubscriber implements EventSubscriberInterface
{
    private const int PAGE = 100;

    /** @var array<int, list<int>> the entries that go with a content being deleted or trashed, by content id */
    private array $doomed = [];

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EntryReader $entries,
        private readonly AssignmentGateway $assignments,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly LocationService $locationService,
        private readonly Repository $repository,
        private readonly EntryReindexer $reindexer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            BeforeCreateContentEvent::class => 'onBeforeCreate',
            BeforePublishVersionEvent::class => 'onBeforePublish',
            BeforeDeleteContentEvent::class => 'onBeforeDelete',
            DeleteContentEvent::class => 'onDelete',
            BeforeTrashEvent::class => 'onBeforeTrash',
            TrashEvent::class => 'onTrash',
            BeforeCopyContentEvent::class => 'onBeforeCopy',
            BeforeCopySubtreeEvent::class => 'onBeforeCopySubtree',
            BeforeCreateLocationEvent::class => 'onBeforeCreateLocation',
            BeforeMoveSubtreeEvent::class => 'onBeforeMove',
        ];
    }

    /** An entry is made below the folder of its taxonomy (the "Create content" list is only a convenience: it cannot be trusted). */
    public function onBeforeCreate(BeforeCreateContentEvent $event): void
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($event->getContentCreateStruct()->contentType->identifier);
        if ($taxonomy === null) {
            return;
        }

        $folder = $this->repository->sudo(fn () => $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy)));
        $structs = $event->getLocationCreateStructs();
        if ($structs === []) {
            throw new BadStateException('locationCreateStructs', sprintf('An entry of the taxonomy "%s" is made below its folder.', $taxonomy));
        }
        foreach ($structs as $struct) {
            $parent = $this->repository->sudo(fn () => $this->locationService->loadLocation($struct->parentLocationId));
            if (!str_starts_with($parent->pathString, $folder->pathString)) {
                throw new BadStateException('locationCreateStructs', sprintf('An entry of the taxonomy "%s" can only be made below its folder.', $taxonomy));
            }
        }
    }

    public function onBeforePublish(BeforePublishVersionEvent $event): void
    {
        $info = $event->getVersionInfo()->getContentInfo();
        $taxonomy = $this->taxonomyOf($info);
        if ($taxonomy === null) {
            return;
        }

        // The event only carries the version: the draft is loaded to read its fields.
        $content = $this->contentService->loadContentByVersionInfo($event->getVersionInfo());
        $identifier = trim((string) $content->getFieldValue($this->configuration->getFieldMapping($taxonomy)['identifier']));
        if ($identifier === '' || preg_match('/^[a-z0-9][a-z0-9_\-]*$/i', $identifier) !== 1 || \strlen($identifier) > 190) {
            throw new InvalidArgumentException('content', sprintf('"%s" is not a valid identifier: letters, digits, "_" and "-", 190 characters at most.', $identifier));
        }
        $existing = $this->entries->findByIdentifier($taxonomy, $identifier);
        if ($existing !== null && $existing->id !== $info->id) {
            throw new InvalidArgumentException('content', sprintf('The identifier "%s" is already used in "%s".', $identifier, $taxonomy));
        }
    }

    public function onBeforeDelete(BeforeDeleteContentEvent $event): void
    {
        $info = $event->getContentInfo();
        $mainLocationId = $info->mainLocationId;
        if ($this->taxonomyOf($info) === null || $mainLocationId === null) {
            return;
        }

        try {
            $location = $this->repository->sudo(fn () => $this->locationService->loadLocation($mainLocationId));
        } catch (NotFoundException) {
            return;
        }
        $this->doomed[$info->id] = $this->contentIdsBelow($location);
    }

    public function onDelete(DeleteContentEvent $event): void
    {
        $this->release($event->getContentInfo()->id);
    }

    public function onBeforeTrash(BeforeTrashEvent $event): void
    {
        $info = $event->getLocation()->getContentInfo();
        if ($this->taxonomyOf($info) !== null) {
            $this->doomed[$info->id] = $this->contentIdsBelow($event->getLocation());
        }
    }

    public function onTrash(TrashEvent $event): void
    {
        $this->release($event->getLocation()->getContentInfo()->id);
    }

    public function onBeforeCopy(BeforeCopyContentEvent $event): void
    {
        $this->refuse($event->getContentInfo(), 'copied');
    }

    public function onBeforeCopySubtree(BeforeCopySubtreeEvent $event): void
    {
        $this->refuse($event->getSubtree()->getContentInfo(), 'copied');
    }

    public function onBeforeCreateLocation(BeforeCreateLocationEvent $event): void
    {
        $this->refuse($event->getContentInfo(), 'given a second location');
    }

    public function onBeforeMove(BeforeMoveSubtreeEvent $event): void
    {
        $taxonomy = $this->taxonomyOf($event->getLocation()->getContentInfo());
        if ($taxonomy === null) {
            return;
        }

        $folder = $this->repository->sudo(fn () => $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy)));
        $target = $event->getNewParentLocation()->pathString;
        if ($target !== $folder->pathString && !str_starts_with($target, $folder->pathString)) {
            throw new BadStateException('newParentLocation', sprintf('An entry of the taxonomy "%s" can only move inside this taxonomy.', $taxonomy));
        }
    }

    /** The entries are gone: so are their assignments, and the index of the contents that used them is brought up to date. */
    private function release(int $contentId): void
    {
        if (!isset($this->doomed[$contentId])) {
            return;
        }
        $users = $this->assignments->findContentIds($this->doomed[$contentId]);
        $this->assignments->deleteByEntries($this->doomed[$contentId]);
        unset($this->doomed[$contentId]);
        $this->reindexer->reindexContents($users);
    }

    /**
     * The content ids of a location and of everything below it, read from the locations: the hidden entries are in it (the reader leaves
     * those out, and what is hidden is trashed or deleted with the rest, so their assignments must go too).
     *
     * @return list<int>
     */
    private function contentIdsBelow(Location $root): array
    {
        return $this->repository->sudo(function () use ($root): array {
            $ids = [];
            $pending = [$root];
            while ($pending !== []) {
                $location = array_pop($pending);
                $ids[] = $location->getContentInfo()->id;
                for ($offset = 0;; $offset += self::PAGE) {
                    $page = $this->locationService->loadLocationChildren($location, $offset, self::PAGE);
                    foreach ($page->locations as $child) {
                        $pending[] = $child;
                    }
                    if ($offset + self::PAGE >= $page->totalCount) {
                        break;
                    }
                }
            }

            return $ids;
        });
    }

    private function refuse(ContentInfo $info, string $what): void
    {
        if ($this->taxonomyOf($info) !== null) {
            throw new BadStateException('content', sprintf('The content of a taxonomy entry cannot be %s: the entry is made, moved and deleted from the taxonomy tree.', $what));
        }
    }

    /** The taxonomy whose entries have contents of this type, or null (the content is not an entry). */
    private function taxonomyOf(ContentInfo $info): ?string
    {
        $type = $this->repository->sudo(fn () => $this->contentTypeService->loadContentType($info->contentTypeId));

        return $this->configuration->getTaxonomyOfContentType($type->identifier);
    }
}
