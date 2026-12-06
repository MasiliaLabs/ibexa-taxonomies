<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\AdminUi\Form\Type\Event\ContentCreateContentTypeChoiceLoaderEvent;
use Ibexa\AdminUi\UniversalDiscovery\Event\ConfigResolveEvent;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The content types of the entries are made from the tree page of their taxonomy: they are left out of the "Create content" list and
 * of the creation in the universal discovery widget.
 *
 * @internal
 */
final class HideEntryTypesSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentTypeService $contentTypeService,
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
        foreach ($event->getContentTypeGroups() as $group => $types) {
            $event->addContentTypeGroup($group, array_filter(
                $types,
                fn (ContentType $type): bool => $this->configuration->getTaxonomyOfContentType($type->identifier) === null,
            ));
        }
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
