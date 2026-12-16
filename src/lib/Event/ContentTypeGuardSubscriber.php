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
 * Keeps the content type of a taxonomy usable: it stays a container, the name field cannot be removed or renamed. Every other field
 * (description, image, and the ones an editor adds) is free. The marker field (`masilia_taxonomy_entry`: the identifier and the parent of
 * the entry) is never translatable and, once required, stays required; it stays on a type that has contents, keeps its taxonomy, and a
 * taxonomy has one marked type.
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
        if ($struct->fieldTypeIdentifier === EntryMarkerType::IDENTIFIER && $struct->isTranslatable) {
            throw new InvalidArgumentException('$fieldDefinitionCreateStruct', 'The taxonomy entry field cannot be translatable: the identifier is the same in every language.');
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
        if ($mapping !== null && $event->getFieldDefinition()->identifier === $mapping['name']) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The field "%s" is used by a taxonomy: it cannot be removed.', $event->getFieldDefinition()->identifier));
        }
    }

    public function onUpdate(BeforeUpdateFieldDefinitionEvent $event): void
    {
        $this->guardMarkerUpdate($event);

        $mapping = $this->mappingOf($event->getContentTypeDraft()->identifier);
        $field = $event->getFieldDefinition();
        if ($mapping === null || $field->identifier !== $mapping['name']) {
            return;
        }

        $struct = $event->getFieldDefinitionUpdateStruct();
        if ($struct->identifier !== null && $struct->identifier !== $field->identifier) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The field "%s" is used by a taxonomy: it cannot be renamed.', $field->identifier));
        }
    }

    private function guardMarkerUpdate(BeforeUpdateFieldDefinitionEvent $event): void
    {
        $field = $event->getFieldDefinition();
        if ($field->fieldTypeIdentifier !== EntryMarkerType::IDENTIFIER) {
            return;
        }

        $struct = $event->getFieldDefinitionUpdateStruct();
        if ($struct->isRequired === false && $field->isRequired) {
            throw new InvalidArgumentException('$fieldDefinitionUpdateStruct', 'The taxonomy entry field stays required: every entry has an identifier.');
        }
        if ($struct->isTranslatable === true) {
            throw new InvalidArgumentException('$fieldDefinitionUpdateStruct', 'The taxonomy entry field cannot be translatable: the identifier is the same in every language.');
        }
        $taxonomy = $struct->fieldSettings['taxonomy'] ?? null;
        $current = $field->getFieldSettings()['taxonomy'] ?? null;
        if ($taxonomy === null || $taxonomy === $current || !$this->contentTypeService->isContentTypeUsed($event->getContentTypeDraft())) {
            return;
        }
        // A taxonomy that was renamed in the configuration: the entries of the old name are the entries of the new one, nothing is repointed
        // to a taxonomy that exists. Any other change would make the entries of one taxonomy appear in another.
        $renamed = \is_string($current) && !$this->configuration->hasTaxonomy($current) && \is_string($taxonomy) && $this->configuration->hasTaxonomy($taxonomy);
        if (!$renamed) {
            throw new InvalidArgumentException('$fieldDefinitionUpdateStruct', 'The taxonomy of the entry field cannot change while the content type has contents (unless the taxonomy was renamed in the configuration).');
        }
    }

    /** @return array<string, string>|null the field mapping of the taxonomy that uses this content type */
    private function mappingOf(string $contentTypeIdentifier): ?array
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier);

        return $taxonomy === null ? null : $this->configuration->getFieldMapping($taxonomy);
    }
}
