<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\ContentForms\Data\Content\ContentCreateData;
use Ibexa\ContentForms\Data\Content\ContentUpdateData;
use Ibexa\ContentForms\Event\ContentFormEvents;
use Ibexa\ContentForms\Event\FormActionEvent;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What the content form of an entry needs from the taxonomy: the parent given by the tree page (?taxonomyParent=) is filled in the
 * create form, and after publish or cancel the editor goes back to the tree page of the taxonomy.
 *
 * @internal
 */
final class EntryFormSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly RequestStack $requests,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ContentFormEvents::CONTENT_PUBLISH => ['back', -10],
            ContentFormEvents::CONTENT_CANCEL => ['back', -10],
        ];
    }

    public function back(FormActionEvent $event): void
    {
        $data = $event->getData();
        $type = $data instanceof ContentCreateData ? $data->contentType : ($data instanceof ContentUpdateData ? $data->contentDraft->getContentType() : null);
        $taxonomy = $type instanceof ContentType ? $this->configuration->getTaxonomyOfContentType($type->identifier) : null;
        if ($taxonomy === null) {
            return;
        }

        $event->setResponse(new RedirectResponse($this->urls->generate('masilia.ibexa_taxonomies.tree', ['taxonomy' => $taxonomy])));
    }

    /** Called by the form extension of the create form (see EntryParentFormExtension). */
    public function prefillParent(FormEvent $event): void
    {
        $data = $event->getData();
        if (!$data instanceof ContentCreateData) {
            return;
        }
        $taxonomy = $this->configuration->getTaxonomyOfContentType($data->contentType->identifier);
        $request = $this->requests->getCurrentRequest();
        $parentId = $request?->query->getInt('taxonomyParent') ?? 0;
        if ($taxonomy === null || $parentId <= 0) {
            return;
        }
        $field = $this->configuration->getFieldMapping($taxonomy)['parent'];
        $fieldData = $data->fieldsData[$field] ?? null;
        if ($fieldData !== null && $fieldData->value instanceof Value) {
            try {
                $fieldData->value = new Value([$this->taxonomies->loadEntry($parentId)->id]);
            } catch (\Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound) {
                // A stale link: the form starts empty.
            }
        }
    }
}
