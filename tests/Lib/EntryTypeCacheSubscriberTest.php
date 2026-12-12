<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\Events\ContentType\DeleteContentTypeEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\PublishContentTypeDraftEvent;
use Masilia\Bundle\IbexaTaxonomies\EventListener\EntryTypeCacheSubscriber;
use Masilia\IbexaTaxonomies\Tree\EntryTypeResolver;
use PHPUnit\Framework\TestCase;

final class EntryTypeCacheSubscriberTest extends TestCase
{
    public function testPublishingOrDeletingAContentTypeReadsTheMapAgain(): void
    {
        $subscribed = EntryTypeCacheSubscriber::getSubscribedEvents();
        self::assertSame('purge', $subscribed[PublishContentTypeDraftEvent::class]);
        self::assertSame('purge', $subscribed[DeleteContentTypeEvent::class]);

        $resolver = $this->createMock(EntryTypeResolver::class);
        $resolver->expects(self::once())->method('purge');
        (new EntryTypeCacheSubscriber($resolver))->purge();
    }
}
