<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeAddFieldDefinitionEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforePublishContentTypeDraftEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeRemoveFieldDefinitionEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeUpdateContentTypeDraftEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeUpdateFieldDefinitionEvent;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerType;
use Masilia\IbexaTaxonomies\Tree\EntryTypeResolver;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the content type of a taxonomy usable: it stays a container, the fields the entry is read from (identifier, name) cannot be removed or
 * renamed, and the identifier keeps its required and translatable flags. Every other field (description, image, and the
 * ones an editor adds) is free. The marker field (`masilia_taxonomy_entry`) is never required (its value is always empty), stays on a type
 * that has contents, keeps its taxonomy, and a taxonomy has one marked type.
 *
 * @internal
 */
final readonly class ContentTypeGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private TaxonomyConfigurationInterface $configuration,
        private EntryTypeResolver $entryTypes,
        private ContentTypeService $contentTypeService,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            BeforeAddFieldDefinitionEvent::class => 'onAdd',
            BeforePublishContentTypeDraftEvent::class => 'onPublish',
            BeforeRemoveFieldDefinitionEvent::class => 'onRemove',
            BeforeUpdateFieldDefinitionEvent::class => 'onUpdate',
            BeforeUpdateContentTypeDraftEvent::class => 'onUpdateType',
        ];
    }

    /** The content of an entry is the parent of the contents of its children (the hierarchy is the location tree): its type must stay a container. */
    public function onUpdateType(BeforeUpdateContentTypeDraftEvent $event): void
    {
        $draft = $event->getContentTypeDraft();
        if ($this->mappingOf($draft->identifier) !== null && $event->getContentTypeUpdateStruct()->isContainer === false) {
            throw new InvalidArgumentException('$contentTypeUpdateStruct', sprintf('The content type "%s" is used by a taxonomy: it must stay a container.', $draft->identifier));
        }
    }

    public function onAdd(BeforeAddFieldDefinitionEvent $event): void
    {
        $struct = $event->getFieldDefinitionCreateStruct();
        if ($struct->fieldTypeIdentifier === EntryMarkerType::IDENTIFIER && $struct->isRequired) {
            throw new InvalidArgumentException('$fieldDefinitionCreateStruct', 'The taxonomy entry field cannot be required: it holds no value.');
        }
    }

    /** A taxonomy is the one of a single content type: a draft that would make a second one is refused. */
    public function onPublish(BeforePublishContentTypeDraftEvent $event): void
    {
        $draft = $event->getContentTypeDraft();
        foreach ($draft->getFieldDefinitionsOfType(EntryMarkerType::IDENTIFIER) as $definition) {
            $taxonomy = $definition->getFieldSettings()['taxonomy'] ?? null;
            $others = \is_string($taxonomy) ? array_values(array_diff($this->entryTypes->map()[$taxonomy] ?? [], [$draft->identifier])) : [];
            if ($others !== []) {
                throw new InvalidArgumentException('$contentTypeDraft', sprintf('The taxonomy "%s" already has its entries in the content type "%s": a taxonomy has one entry content type.', $taxonomy, $others[0]));
            }
        }
    }

    public function onRemove(BeforeRemoveFieldDefinitionEvent $event): void
    {
        if ($event->getFieldDefinition()->fieldTypeIdentifier === EntryMarkerType::IDENTIFIER && $this->contentTypeService->isContentTypeUsed($event->getContentTypeDraft())) {
            throw new InvalidArgumentException('$fieldDefinition', 'The taxonomy entry field cannot be removed while the content type has contents: they would stop being entries.');
        }

        $mapping = $this->mappingOf($event->getContentTypeDraft()->identifier);
        if ($mapping !== null && \in_array($event->getFieldDefinition()->identifier, [$mapping['identifier'], $mapping['name']], true)) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The field "%s" is used by a taxonomy: it cannot be removed.', $event->getFieldDefinition()->identifier));
        }
    }

    public function onUpdate(BeforeUpdateFieldDefinitionEvent $event): void
    {
        $this->guardMarkerUpdate($event);

        $mapping = $this->mappingOf($event->getContentTypeDraft()->identifier);
        $field = $event->getFieldDefinition();
        if ($mapping === null || !\in_array($field->identifier, [$mapping['identifier'], $mapping['name']], true)) {
            return;
        }

        $struct = $event->getFieldDefinitionUpdateStruct();
        if ($struct->identifier !== null && $struct->identifier !== $field->identifier) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The field "%s" is used by a taxonomy: it cannot be renamed.', $field->identifier));
        }
        if (!\in_array($field->identifier, [$mapping['identifier']], true)) {
            return;
        }
        if ($struct->isRequired !== null && $struct->isRequired !== $field->isRequired) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The "required" flag of "%s" cannot change: a taxonomy uses it.', $field->identifier));
        }
        if ($struct->isTranslatable !== null && $struct->isTranslatable !== $field->isTranslatable) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The "translatable" flag of "%s" cannot change: a taxonomy uses it.', $field->identifier));
        }
    }

    private function guardMarkerUpdate(BeforeUpdateFieldDefinitionEvent $event): void
    {
        $field = $event->getFieldDefinition();
        if ($field->fieldTypeIdentifier !== EntryMarkerType::IDENTIFIER) {
            return;
        }

        $struct = $event->getFieldDefinitionUpdateStruct();
        if ($struct->isRequired === true) {
            throw new InvalidArgumentException('$fieldDefinitionUpdateStruct', 'The taxonomy entry field cannot be required: it holds no value.');
        }
        $taxonomy = $struct->fieldSettings['taxonomy'] ?? null;
        if ($taxonomy !== null && $taxonomy !== ($field->getFieldSettings()['taxonomy'] ?? null) && $this->contentTypeService->isContentTypeUsed($event->getContentTypeDraft())) {
            throw new InvalidArgumentException('$fieldDefinitionUpdateStruct', 'The taxonomy of the entry field cannot change while the content type has contents.');
        }
    }

    /** @return array<string, string>|null the field mapping of the taxonomy that uses this content type */
    private function mappingOf(string $contentTypeIdentifier): ?array
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier);

        return $taxonomy === null ? null : $this->configuration->getFieldMapping($taxonomy);
    }
}
