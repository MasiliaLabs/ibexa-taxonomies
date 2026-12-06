<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeRemoveFieldDefinitionEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeUpdateFieldDefinitionEvent;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the content type of a taxonomy usable: the fields the entry is read from (identifier, parent, name) cannot be removed or
 * renamed, and the identifier and the parent keep their required and translatable flags. Every other field (description, image, and the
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
        ];
    }

    public function onRemove(BeforeRemoveFieldDefinitionEvent $event): void
    {
        $mapping = $this->mappingOf($event->getContentTypeDraft()->identifier);
        if ($mapping !== null && \in_array($event->getFieldDefinition()->identifier, [$mapping['identifier'], $mapping['parent'], $mapping['name']], true)) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The field "%s" is used by a taxonomy: it cannot be removed.', $event->getFieldDefinition()->identifier));
        }
    }

    public function onUpdate(BeforeUpdateFieldDefinitionEvent $event): void
    {
        $mapping = $this->mappingOf($event->getContentTypeDraft()->identifier);
        $field = $event->getFieldDefinition();
        if ($mapping === null || !\in_array($field->identifier, [$mapping['identifier'], $mapping['parent'], $mapping['name']], true)) {
            return;
        }

        $struct = $event->getFieldDefinitionUpdateStruct();
        if ($struct->identifier !== null && $struct->identifier !== $field->identifier) {
            throw new InvalidArgumentException('$fieldDefinition', sprintf('The field "%s" is used by a taxonomy: it cannot be renamed.', $field->identifier));
        }
        if (!\in_array($field->identifier, [$mapping['identifier'], $mapping['parent']], true)) {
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
