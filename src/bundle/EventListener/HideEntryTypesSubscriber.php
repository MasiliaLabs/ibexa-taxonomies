<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\AdminUi\Form\Type\Event\ContentCreateContentTypeChoiceLoaderEvent;
use Ibexa\AdminUi\UniversalDiscovery\Event\ConfigResolveEvent;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The content types of the entries are made under their taxonomy (in the content tree, below its folder or one of its entries): there
 * the "Create content" list offers that type only, and everywhere else the types are left out of the list and of the creation in the
 * universal discovery widget.
 *
 * @internal
 */
final class HideEntryTypesSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentTypeService $contentTypeService,
        private readonly RequestStack $requests,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ContentCreateContentTypeChoiceLoaderEvent::RESOLVE_CONTENT_TYPES => 'hideInList',
            ConfigResolveEvent::NAME => ['hideInUdw', -10],
        ];
    }

    public function hideInList(ContentCreateContentTypeChoiceLoaderEvent $event): void
    {
        // The list only guides the editor. When the form is submitted Ibexa builds it again without the target location, so the types
        // are not filtered then (a choice that was offered would be refused): ContentEventsSubscriber refuses an entry made outside its folder.
        if ($this->requests->getCurrentRequest()?->isMethod('POST') === true) {
            return;
        }

        $taxonomy = $this->taxonomyOf($event->getTargetLocation());
        foreach ($event->getContentTypeGroups() as $group => $types) {
            // Under a taxonomy (its folder or one of its entries) only the entry type of that taxonomy is offered; elsewhere none is.
            $event->addContentTypeGroup($group, array_filter(
                $types,
                fn (ContentType $type): bool => $taxonomy === null
                    ? $this->configuration->getTaxonomyOfContentType($type->identifier) === null
                    : $type->identifier === $this->configuration->getContentType($taxonomy),
            ));
        }
    }

    /** The taxonomy a location belongs to: the one whose folder it is, or whose entry type its content has. */
    private function taxonomyOf(?Location $location): ?string
    {
        if ($location === null) {
            return null;
        }
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            if ($location->remoteId === $this->configuration->getParentLocationRemoteId($taxonomy)) {
                return $taxonomy;
            }
        }

        return $this->configuration->getTaxonomyOfContentType($this->contentTypeService->loadContentType($location->getContentInfo()->contentTypeId)->identifier);
    }

    public function hideInUdw(ConfigResolveEvent $event): void
    {
        if ($event->getConfigName() !== 'create') {
            return;
        }

        $eligible = [];
        foreach ($this->contentTypeService->loadContentTypeGroups() as $group) {
            foreach ($this->contentTypeService->loadContentTypes($group) as $type) {
                if ($this->configuration->getTaxonomyOfContentType($type->identifier) === null) {
                    $eligible[] = $type->identifier;
                }
            }
        }

        $config = $event->getConfig();
        $config['allowed_content_types'] = ($config['allowed_content_types'] ?? null) !== null
            ? array_values(array_intersect($config['allowed_content_types'], $eligible))
            : array_values(array_unique($eligible));
        $event->setConfig($config);
    }
}
