<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\ContentForms\Event\ContentCreateFieldOptionsEvent;
use Ibexa\ContentForms\Event\ContentFormEvents;
use Ibexa\ContentForms\Event\ContentUpdateFieldOptionsEvent;
use Ibexa\ContentForms\Event\StructFieldOptionsEvent;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Validator\UniqueEntryIdentifier;
use Masilia\IbexaTaxonomies\Validator\ValidEntryParent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * In the content form of an entry: the identifier must be free, the parent must not be the entry or something below it. A message at
 * the field, before the editor publishes (the publish checks the same, with an exception).
 *
 * @internal
 */
final class ContentEditValidationSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ContentFormEvents::CONTENT_EDIT_FIELD_OPTIONS => 'onEdit',
            ContentFormEvents::CONTENT_CREATE_FIELD_OPTIONS => 'onCreate',
        ];
    }

    public function onEdit(ContentUpdateFieldOptionsEvent $event): void
    {
        $this->attach($event, $event->getContent()->getContentType()->identifier, $event->getContent()->id);
    }

    public function onCreate(ContentCreateFieldOptionsEvent $event): void
    {
        $this->attach($event, $event->getContentCreateStruct()->contentType->identifier, null);
    }

    private function attach(StructFieldOptionsEvent $event, string $contentTypeIdentifier, ?int $contentId): void
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier);
        if ($taxonomy === null) {
            return;
        }
        $mapping = $this->configuration->getFieldMapping($taxonomy);
        $field = $event->getFieldData()->fieldDefinition->identifier;

        $constraint = match ($field) {
            $mapping['identifier'] => new UniqueEntryIdentifier(['taxonomy' => $taxonomy]),
            $mapping['parent'] => new ValidEntryParent(['taxonomy' => $taxonomy, 'contentId' => $contentId]),
            default => null,
        };
        if ($constraint === null) {
            return;
        }

        $event->setOptions([
            ...$event->getOptions(),
            'constraints' => [...($event->getOptions()['constraints'] ?? []), $constraint],
            'error_mapping' => [...($event->getOptions()['error_mapping'] ?? []), '.' => 'value'],
        ]);
    }
}
