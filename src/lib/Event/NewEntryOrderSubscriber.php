<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Repository;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Tree\EntryWriter;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The entries are in a manual order: the children of a folder or of an entry are sorted by priority. An entry made anywhere (the
 * service, the REST API, or the content forms of the admin) takes the last place among its siblings when its first version is
 * published, and its own children are sorted by priority.
 *
 * @internal
 */
final class NewEntryOrderSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentTypeService $contentTypeService,
        private readonly Repository $repository,
        private readonly EntryWriter $writer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PublishVersionEvent::class => 'onPublish'];
    }

    public function onPublish(PublishVersionEvent $event): void
    {
        $content = $event->getContent();
        if ($content->versionInfo->versionNo !== 1 || $content->contentInfo->mainLocationId === null) {
            return;
        }

        $type = $this->repository->sudo(fn () => $this->contentTypeService->loadContentType($content->contentInfo->contentTypeId));
        if ($this->configuration->getTaxonomyOfContentType($type->identifier) !== null) {
            $this->writer->placeLast($content->id);
        }
    }
}
