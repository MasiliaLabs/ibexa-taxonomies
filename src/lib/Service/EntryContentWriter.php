<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Service;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentStruct;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\FieldType\ImageAsset\Value as ImageAssetValue;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/**
 * Works on the content item of the entries with the repository, as the user the service was asked by: the service has checked
 * masilia_taxonomy/manage, so the content permissions are not asked again (sudo).
 *
 * @internal
 */
final class EntryContentWriter implements EntryContentWriterInterface
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly LocationService $locationService,
        private readonly Repository $repository,
    ) {
    }

    public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $icon, ?string $color): array
    {
        return $this->repository->sudo(function () use ($taxonomy, $identifier, $names, $mainLanguage, $parentId, $descriptions, $imageContentId, $icon, $color): array {
            $type = $this->contentTypeService->loadContentTypeByIdentifier($this->configuration->getContentType($taxonomy));
            $mapping = $this->configuration->getFieldMapping($taxonomy);
            $struct = $this->contentService->newContentCreateStruct($type, $mainLanguage);

            foreach ($names as $language => $name) {
                $this->setField($struct, $type, $mapping['name'], $name, $language, $mainLanguage);
            }
            $this->setField($struct, $type, $mapping['identifier'], $identifier, $mainLanguage, $mainLanguage);
            $this->setField($struct, $type, $mapping['parent'], $parentId === null ? [] : [$parentId], $mainLanguage, $mainLanguage);

            $rowValues = $this->apply($struct, $type, $mapping, $mainLanguage, $descriptions, $imageContentId, $icon, $color);

            $folder = $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy));
            $draft = $this->contentService->createContent($struct, [$this->locationService->newLocationCreateStruct($folder->id)]);
            $content = $this->contentService->publishVersion($draft->versionInfo);

            return ['contentId' => $content->id, 'rowValues' => $rowValues];
        });
    }

    /**
     * Makes the content of an entry that has none (a row from before the entries were contents). The row keeps its id: $link is called
     * with the id of the draft content before it is published, so the publication finds the row and updates it instead of adding one.
     *
     * @param \Closure(int): void $link
     */
    public function createForEntry(TaxonomyEntry $entry, \Closure $link): int
    {
        return $this->repository->sudo(function () use ($entry, $link): int {
            $type = $this->contentTypeService->loadContentTypeByIdentifier($this->configuration->getContentType($entry->taxonomy));
            $mapping = $this->configuration->getFieldMapping($entry->taxonomy);
            $main = $entry->mainLanguageCode;
            $struct = $this->contentService->newContentCreateStruct($type, $main);

            foreach ($entry->names as $language => $name) {
                $this->setField($struct, $type, $mapping['name'], $name, $language, $main);
            }
            $this->setField($struct, $type, $mapping['identifier'], $entry->identifier, $main, $main);
            $this->setField($struct, $type, $mapping['parent'], $entry->parentId === null ? [] : [$entry->parentId], $main, $main);
            // What the type has no field for stays in the row, which is not touched here.
            $this->apply($struct, $type, $mapping, $main, $entry->descriptions, $entry->imageContentId, $entry->icon, $entry->color);

            $folder = $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($entry->taxonomy));
            $draft = $this->contentService->createContent($struct, [$this->locationService->newLocationCreateStruct($folder->id)]);
            $link($draft->id);

            return $this->contentService->publishVersion($draft->versionInfo)->id;
        });
    }

    public function update(TaxonomyEntry $entry, ?string $identifier, ?array $names, ?array $descriptions, ?int $imageContentId, ?string $icon, ?string $color): array
    {
        if ($entry->contentId === null) {
            throw new InvalidTaxonomyEntry(sprintf('The entry "%s" has no content.', $entry->identifier));
        }

        return $this->repository->sudo(function () use ($entry, $identifier, $names, $descriptions, $imageContentId, $icon, $color): array {
            $info = $this->contentService->loadContentInfo((int) $entry->contentId);
            $type = $this->contentTypeService->loadContentType($info->contentTypeId);
            $mapping = $this->configuration->getFieldMapping($entry->taxonomy);
            $draft = $this->contentService->createContentDraft($info);
            $struct = $this->contentService->newContentUpdateStruct();
            $struct->initialLanguageCode = $entry->mainLanguageCode;

            if ($identifier !== null) {
                $this->setField($struct, $type, $mapping['identifier'], $identifier, $entry->mainLanguageCode, $entry->mainLanguageCode);
            }
            foreach ($names ?? [] as $language => $name) {
                $this->setField($struct, $type, $mapping['name'], $name, $language, $entry->mainLanguageCode);
            }
            if ($descriptions !== null) {
                // A language the new descriptions leave out is emptied.
                $descriptions += array_fill_keys(array_diff(array_keys($entry->descriptions), array_keys($descriptions)), '');
            }
            $rowValues = $this->apply($struct, $type, $mapping, $entry->mainLanguageCode, $descriptions ?? [], $imageContentId, $icon, $color, $descriptions !== null);

            $this->contentService->publishVersion($this->contentService->updateContent($draft->versionInfo, $struct)->versionInfo);

            return $rowValues;
        });
    }

    public function setParent(TaxonomyEntry $entry, ?int $parentId): void
    {
        if ($entry->contentId === null) {
            throw new InvalidTaxonomyEntry(sprintf('The entry "%s" has no content.', $entry->identifier));
        }

        $this->repository->sudo(function () use ($entry, $parentId): void {
            $info = $this->contentService->loadContentInfo((int) $entry->contentId);
            $type = $this->contentTypeService->loadContentType($info->contentTypeId);
            $draft = $this->contentService->createContentDraft($info);
            $struct = $this->contentService->newContentUpdateStruct();
            $struct->initialLanguageCode = $entry->mainLanguageCode;
            $this->setField($struct, $type, $this->configuration->getFieldMapping($entry->taxonomy)['parent'], $parentId === null ? [] : [$parentId], $entry->mainLanguageCode, $entry->mainLanguageCode);

            $this->contentService->publishVersion($this->contentService->updateContent($draft->versionInfo, $struct)->versionInfo);
        });
    }

    public function delete(int $contentId): void
    {
        $this->repository->sudo(function () use ($contentId): void {
            $this->contentService->deleteContent($this->contentService->loadContentInfo($contentId));
        });
    }

    /**
     * Puts description, image, icon and color in the fields the type has for them.
     *
     * @param array<string, string> $mapping
     * @param array<string, string> $descriptions
     *
     * @return array<string, mixed> what could not go in the content: the columns of the row
     */
    private function apply(ContentStruct $struct, ContentType $type, array $mapping, string $mainLanguage, array $descriptions, ?int $imageContentId, ?string $icon, ?string $color, bool $descriptionsGiven = true): array
    {
        $rowValues = [];

        if ($descriptionsGiven) {
            if ($type->getFieldDefinition($mapping['description']) !== null) {
                foreach ($descriptions as $language => $text) {
                    $this->setField($struct, $type, $mapping['description'], $text, $language, $mainLanguage);
                }
            } elseif ($descriptions !== []) {
                $rowValues['descriptions'] = $descriptions;
            }
        }
        if ($imageContentId !== null) {
            if ($type->getFieldDefinition($mapping['image']) !== null) {
                $this->setField($struct, $type, $mapping['image'], new ImageAssetValue($imageContentId > 0 ? $imageContentId : null), $mainLanguage, $mainLanguage);
            } else {
                $rowValues['image_content_id'] = $imageContentId > 0 ? $imageContentId : null;
            }
        }
        foreach (['icon' => $icon, 'color' => $color] as $key => $value) {
            if ($value === null) {
                continue;
            }
            if ($type->getFieldDefinition($mapping[$key]) !== null) {
                $this->setField($struct, $type, $mapping[$key], $value, $mainLanguage, $mainLanguage);
            } else {
                $rowValues[$key] = $value === '' ? null : $value;
            }
        }

        return $rowValues;
    }

    /** Sets a field of the type; a field the type does not have is left out, and a field that is not translatable only takes the main language. */
    private function setField(ContentStruct $struct, ContentType $type, string $identifier, mixed $value, string $language, string $mainLanguage): void
    {
        $definition = $type->getFieldDefinition($identifier);
        if ($definition === null) {
            return;
        }
        if (!$definition->isTranslatable && $language !== $mainLanguage) {
            return;
        }

        $struct->setField($identifier, $value, $definition->isTranslatable ? $language : null);
    }
}
