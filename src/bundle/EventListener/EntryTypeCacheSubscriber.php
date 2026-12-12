<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\Contracts\Core\Repository\Events\ContentType\DeleteContentTypeEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\PublishContentTypeDraftEvent;
use Masilia\IbexaTaxonomies\Tree\EntryTypeResolver;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** A content type that is published or deleted may gain or lose the marker field: the map of the entry types is read again. @internal */
final readonly class EntryTypeCacheSubscriber implements EventSubscriberInterface
{
    public function __construct(private EntryTypeResolver $resolver)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PublishContentTypeDraftEvent::class => 'purge',
            DeleteContentTypeEvent::class => 'purge',
        ];
    }

    public function purge(): void
    {
        $this->resolver->purge();
    }
}
