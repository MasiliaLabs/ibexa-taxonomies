<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentStruct;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\FieldType\ImageAsset\Value as ImageAssetValue;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerFields;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;

/**
 * Works on the content item of the entries with the repository. The service has checked masilia_taxonomy/manage, so the content
 * permissions are not asked again (sudo).
 *
 * @internal
 */
final readonly class ContentEntryWriter implements EntryWriter
{
    /** The gap between two priorities: room to put an entry between two others by hand. */
    private const int STEP = 10;

    private const int PAGE = 100;

    public function __construct(
        private TaxonomyConfigurationInterface $configuration,
        private ContentService $contentService,
        private ContentTypeService $contentTypeService,
        private LocationService $locationService,
        private Repository $repository,
    ) {
    }

    public function create(string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $descriptions, ?int $imageContentId, ?string $remoteId, ?string $scope = null): int
    {
        return $this->repository->sudo(function () use ($taxonomy, $identifier, $names, $mainLanguage, $parentId, $descriptions, $imageContentId, $remoteId, $scope): int {
            $type = $this->contentTypeService->loadContentTypeByIdentifier($this->configuration->getContentType($taxonomy));
            $mapping = $this->configuration->getFieldMapping($taxonomy);
            $struct = $this->contentService->newContentCreateStruct($type, $mainLanguage);
            if ($remoteId !== null) {
                $struct->remoteId = $remoteId;
            }

            foreach ($names as $language => $name) {
                $this->setField($struct, $type, $mapping['name'], $name, $language, $mainLanguage);
            }
            $this->setMarker($struct, $type, new EntryMarkerValue($identifier, $parentId));
            $this->apply($struct, $type, $mapping, $mainLanguage, $descriptions, $imageContentId);

            $parent = $this->parentLocation($taxonomy, $parentId, $scope);
            $draft = $this->contentService->createContent($struct, [$this->locationService->newLocationCreateStruct($parent->id)]);

            return $this->contentService->publishVersion($draft->versionInfo)->id;
        });
    }

    public function update(TaxonomyEntry $entry, ?string $identifier, ?array $names, ?array $descriptions, ?int $imageContentId): void
    {
        $this->repository->sudo(function () use ($entry, $identifier, $names, $descriptions, $imageContentId): void {
            $info = $this->contentService->loadContentInfo($entry->id);
            $type = $this->contentTypeService->loadContentType($info->contentTypeId);
            $mapping = $this->configuration->getFieldMapping($entry->taxonomy);
            $draft = $this->contentService->createContentDraft($info);
            $struct = $this->contentService->newContentUpdateStruct();
            $struct->initialLanguageCode = $entry->mainLanguageCode;

            if ($identifier !== null) {
                $this->setMarker($struct, $type, new EntryMarkerValue($identifier, $entry->parentId));
            }
            foreach ($names ?? [] as $language => $name) {
                $this->setField($struct, $type, $mapping['name'], $name, $language, $entry->mainLanguageCode);
            }
            if ($descriptions !== null) {
                // A language the new descriptions leave out is emptied.
                $descriptions += array_fill_keys(array_diff(array_keys($entry->descriptions), array_keys($descriptions)), '');
            }
            $this->apply($struct, $type, $mapping, $entry->mainLanguageCode, $descriptions ?? [], $imageContentId, $descriptions !== null);

            $this->contentService->publishVersion($this->contentService->updateContent($draft->versionInfo, $struct)->versionInfo);
        });
    }

    public function move(TaxonomyEntry $entry, ?int $parentId): void
    {
        $this->repository->sudo(function () use ($entry, $parentId): void {
            $location = $this->locationService->loadLocation((int) $this->contentService->loadContentInfo($entry->id)->mainLocationId);
            $this->locationService->moveSubtree($location, $this->parentLocation($entry->taxonomy, $parentId, $entry->scope));
            $this->placeLast($entry->id, true);
        });
    }

    public function order(string $taxonomy, ?int $parentId, array $orderedIds, bool $dryRun = false, ?string $scope = null): int
    {
        return $this->repository->sudo(function () use ($taxonomy, $parentId, $orderedIds, $dryRun, $scope): int {
            $changed = 0;
            $parent = $this->parentLocation($taxonomy, $parentId, $scope);
            if ($parent->sortField !== Location::SORT_FIELD_PRIORITY || $parent->sortOrder !== Location::SORT_ORDER_ASC) {
                ++$changed;
                if (!$dryRun) {
                    $this->sortByPriority($parent);
                }
            }
            foreach ($orderedIds as $index => $id) {
                $location = $this->locationService->loadLocation((int) $this->contentService->loadContentInfo($id)->mainLocationId);
                $priority = ($index + 1) * self::STEP;
                if ($location->priority !== $priority) {
                    ++$changed;
                    if (!$dryRun) {
                        $struct = $this->locationService->newLocationUpdateStruct();
                        $struct->priority = $priority;
                        $this->locationService->updateLocation($location, $struct);
                    }
                }
            }

            return $changed;
        });
    }

    public function placeLast(int $id, bool $force = false): void
    {
        $this->repository->sudo(function () use ($id, $force): void {
            $location = $this->locationService->loadLocation((int) $this->contentService->loadContentInfo($id)->mainLocationId);
            if ($location->sortField !== Location::SORT_FIELD_PRIORITY || $location->sortOrder !== Location::SORT_ORDER_ASC) {
                $this->sortByPriority($location);
            }
            if (!$force && $location->priority !== 0) {
                return;
            }

            $last = 0;
            $parent = $this->locationService->loadLocation($location->parentLocationId);
            for ($offset = 0;; $offset += self::PAGE) {
                $page = $this->locationService->loadLocationChildren($parent, $offset, self::PAGE);
                foreach ($page->locations as $sibling) {
                    if ($sibling->id !== $location->id) {
                        $last = max($last, $sibling->priority);
                    }
                }
                if ($offset + self::PAGE >= $page->totalCount) {
                    break;
                }
            }
            $struct = $this->locationService->newLocationUpdateStruct();
            $struct->priority = $last + self::STEP;
            $this->locationService->updateLocation($location, $struct);
        });
    }

    private function sortByPriority(Location $location): void
    {
        $struct = $this->locationService->newLocationUpdateStruct();
        $struct->sortField = Location::SORT_FIELD_PRIORITY;
        $struct->sortOrder = Location::SORT_ORDER_ASC;
        $this->locationService->updateLocation($location, $struct);
    }

    public function delete(int $id): void
    {
        $this->repository->sudo(function () use ($id): void {
            $this->contentService->deleteContent($this->contentService->loadContentInfo($id));
        });
    }

    /** The location the entries of the parent go under: the one of the parent entry, or the folder of the scope, or the folder of the taxonomy. */
    private function parentLocation(string $taxonomy, ?int $parentId, ?string $scope = null): Location
    {
        if ($parentId === null) {
            $remoteId = $scope !== null && $this->configuration->isScoped($taxonomy)
                ? $this->configuration->getScopeFolderRemoteId($taxonomy, $scope)
                : $this->configuration->getParentLocationRemoteId($taxonomy);

            return $this->locationService->loadLocationByRemoteId($remoteId);
        }

        return $this->locationService->loadLocation((int) $this->contentService->loadContentInfo($parentId)->mainLocationId);
    }

    /**
     * Puts description and image in the fields the type has for them (an entry whose type has none cannot carry them).
     *
     * @param array<string, string> $mapping
     * @param array<string, string> $descriptions
     */
    private function apply(ContentStruct $struct, ContentType $type, array $mapping, string $mainLanguage, array $descriptions, ?int $imageContentId, bool $descriptionsGiven = true): void
    {
        if ($descriptionsGiven) {
            foreach ($descriptions as $language => $text) {
                $this->setField($struct, $type, $mapping['description'], $text, $language, $mainLanguage);
            }
        }
        if ($imageContentId !== null) {
            $this->setField($struct, $type, $mapping['image'], new ImageAssetValue($imageContentId > 0 ? $imageContentId : null), $mainLanguage, $mainLanguage);
        }
    }

    /** Puts the identifier and the parent of the entry in the marker field of its type (not translatable: the same in every language). */
    private function setMarker(ContentStruct $struct, ContentType $type, EntryMarkerValue $value): void
    {
        $field = EntryMarkerFields::fieldIdentifier($type);
        if ($field !== null) {
            $struct->setField($field, $value);
        }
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
