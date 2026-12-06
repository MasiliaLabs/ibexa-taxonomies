<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\FieldType\ImageAsset\Value as ImageAssetValue;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;

/**
 * Keeps the row of an entry (the tree) in step with the content item that holds its fields: what the content says (identifier,
 * names, main language, parent) is what the row has.
 *
 * @internal
 */
final class ContentSynchronizer
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EntryGateway $entries,
        private readonly TaxonomyService $taxonomies,
        private readonly ContentService $contentService,
        private readonly Repository $repository,
    ) {
    }

    /** The taxonomy whose entries have contents of this type, or null. */
    public function taxonomyOf(Content $content): ?string
    {
        return $this->configuration->getTaxonomyOfContentType($content->getContentType()->identifier);
    }

    /**
     * Makes or updates the row of the entry the content is the content of.
     *
     * @throws InvalidTaxonomyEntry
     */
    public function synchronize(Content $content): ?TaxonomyEntry
    {
        $taxonomy = $this->taxonomyOf($content);
        if ($taxonomy === null) {
            return null;
        }

        return $this->taxonomies->upsertFromContent($content->id, $taxonomy, $this->identifierOf($content, $taxonomy), $this->namesOf($content), $content->contentInfo->mainLanguageCode, $this->parentOf($content, $taxonomy), $this->attributesOf($content, $taxonomy));
    }

    /**
     * What is wrong with publishing this content as an entry, before it is published.
     *
     * @throws InvalidTaxonomyEntry
     */
    public function assertPublishable(Content $content): void
    {
        $taxonomy = $this->taxonomyOf($content);
        if ($taxonomy === null) {
            return;
        }

        $this->taxonomies->checkContentEntry($content->id, $taxonomy, $this->identifierOf($content, $taxonomy), $this->parentOf($content, $taxonomy));
    }

    /** Whether the content is the content of an entry of a taxonomy. */
    public function isEntryContent(ContentInfo $info): bool
    {
        return $this->entries->findByContentId($info->id) !== null;
    }

    /**
     * Before the content of an entry is deleted: the contents of the entries below it go too (each removes its own row).
     */
    public function deleteDescendantContents(ContentInfo $info): void
    {
        $entry = $this->entries->findByContentId($info->id);
        if ($entry === null) {
            return;
        }

        foreach ($this->entries->findChildren($entry->taxonomy, $entry->id) as $child) {
            if ($child->contentId === null) {
                continue;
            }
            // Whoever may delete the entry may delete what is below it.
            $this->repository->sudo(fn () => $this->contentService->deleteContent($this->contentService->loadContentInfo($child->contentId)));
        }
    }

    /** After the content of an entry is deleted: its row, and what is left below it. */
    public function removeEntryOfContent(ContentInfo $info): void
    {
        $this->taxonomies->removeForContent($info->id);
    }

    private function identifierOf(Content $content, string $taxonomy): string
    {
        return trim((string) $content->getFieldValue($this->configuration->getFieldMapping($taxonomy)['identifier']));
    }

    private function parentOf(Content $content, string $taxonomy): ?int
    {
        $value = $content->getFieldValue($this->configuration->getFieldMapping($taxonomy)['parent']);

        return $value instanceof Value ? ($value->entryIds[0] ?? null) : null;
    }

    /**
     * What the optional fields of the content type (description, image, icon, color) give to the row. A key is left out when the
     * content type has no such field: the row keeps what it has.
     *
     * @return array{descriptions?: array<string, string>, image_content_id?: ?int, icon?: ?string, color?: ?string}
     */
    private function attributesOf(Content $content, string $taxonomy): array
    {
        $mapping = $this->configuration->getFieldMapping($taxonomy);
        $type = $content->getContentType();
        $attributes = [];

        if ($type->getFieldDefinition($mapping['description']) !== null) {
            $descriptions = [];
            foreach ($content->versionInfo->languageCodes as $language) {
                $text = trim((string) $content->getFieldValue($mapping['description'], $language));
                if ($text !== '') {
                    $descriptions[$language] = $text;
                }
            }
            $attributes['descriptions'] = $descriptions;
        }
        if ($type->getFieldDefinition($mapping['image']) !== null) {
            $image = $content->getFieldValue($mapping['image']);
            $id = $image instanceof ImageAssetValue ? $image->destinationContentId : null;
            $attributes['image_content_id'] = $id !== null && (int) $id > 0 ? (int) $id : null;
        }
        foreach (['icon', 'color'] as $key) {
            if ($type->getFieldDefinition($mapping[$key]) !== null) {
                $text = trim((string) $content->getFieldValue($mapping[$key]));
                $attributes[$key] = $text === '' ? null : $text;
            }
        }

        return $attributes;
    }

    /** @return array<string, string> */
    private function namesOf(Content $content): array
    {
        return array_map('strval', $content->versionInfo->getNames());
    }
}
