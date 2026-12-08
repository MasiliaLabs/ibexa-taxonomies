<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeRemoveFieldDefinitionEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeUpdateContentTypeDraftEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeUpdateFieldDefinitionEvent;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the content type of a taxonomy usable: it stays a container, the fields the entry is read from (identifier, name) cannot be removed or
 * renamed, and the identifier keeps its required and translatable flags. Every other field (description, image, and the
 * ones an editor adds) is free.
 *
 * @internal
 */
final class ContentTypeGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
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

    public function onRemove(BeforeRemoveFieldDefinitionEvent $event): void
    {
        $mapping = $this->mappingOf($event->getContentTypeDraft()->identifier);
        if ($mapping !== null && \in_array($event->getFieldDefinition()->identifier, [$mapping['identifier'], $mapping['name']], true)) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The field "%s" is used by a taxonomy: it cannot be removed.', $event->getFieldDefinition()->identifier));
        }
    }

    public function onUpdate(BeforeUpdateFieldDefinitionEvent $event): void
    {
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

    /** @return array<string, string>|null the field mapping of the taxonomy that uses this content type */
    private function mappingOf(string $contentTypeIdentifier): ?array
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier);

        return $taxonomy === null ? null : $this->configuration->getFieldMapping($taxonomy);
    }
}
