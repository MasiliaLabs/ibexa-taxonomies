<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\ContentForms\Data\Content\ContentCreateData;
use Ibexa\ContentForms\Event\ContentCreateFieldOptionsEvent;
use Ibexa\ContentForms\Event\ContentFormEvents;
use Ibexa\ContentForms\Event\ContentUpdateFieldOptionsEvent;
use Ibexa\ContentForms\Event\StructFieldOptionsEvent;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerType;
use Masilia\IbexaTaxonomies\Scope\ScopeFolders;
use Masilia\IbexaTaxonomies\Validator\UniqueEntryIdentifier;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * In the content form of an entry: the identifier must be free, the parent must not be the entry or something below it. A message at
 * the field, before the editor publishes (the publish checks the same, with an exception).
 *
 * @internal
 */
final readonly class ContentEditValidationSubscriber implements EventSubscriberInterface
{
    public function __construct(private TaxonomyConfigurationInterface $configuration, private ScopeFolders $scopeFolders)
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
        $content = $event->getContent();
        $this->attach($event, $content->getContentType()->identifier, fn (string $taxonomy): ?string => $this->scopeFolders->scopeOfContent($taxonomy, $content->contentInfo, $content->versionInfo));
    }

    public function onCreate(ContentCreateFieldOptionsEvent $event): void
    {
        $struct = $event->getContentCreateStruct();
        $this->attach($event, $struct->contentType->identifier, function (string $taxonomy) use ($struct): ?string {
            $locations = $struct instanceof ContentCreateData ? $struct->getLocationStructs() : [];

            return $locations === [] ? null : $this->scopeFolders->scopeOfLocationId($taxonomy, $locations[0]->parentLocationId);
        });
    }

    /** @param callable(string): ?string $scopeOf the scope (site) the entry is in, found from where it is or will be made */
    private function attach(StructFieldOptionsEvent $event, string $contentTypeIdentifier, callable $scopeOf): void
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier);
        if ($taxonomy === null) {
            return;
        }
        // The identifier is in the marker field.
        if ($event->getFieldData()->getFieldDefinition()->fieldTypeIdentifier !== EntryMarkerType::IDENTIFIER) {
            return;
        }
        $constraint = new UniqueEntryIdentifier(['taxonomy' => $taxonomy, 'scope' => $scopeOf($taxonomy)]);

        $event->setOptions([
            ...$event->getOptions(),
            'constraints' => [...($event->getOptions()['constraints'] ?? []), $constraint],
            'error_mapping' => [...($event->getOptions()['error_mapping'] ?? []), '.' => 'value'],
        ]);
    }
}
