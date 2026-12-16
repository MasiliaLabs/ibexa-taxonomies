<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Core\FieldType\ImageAsset\Value as ImageAssetValue;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerFields;

/**
 * Makes the entry a content item is: the id of the content is the id of the entry, the marker field gives its identifier, the fields the
 * configuration maps give its description and image, the names of the version give its names.
 *
 * @internal
 */
final readonly class EntryFactory
{
    public function __construct(private TaxonomyConfigurationInterface $configuration)
    {
    }

    /**
     * @param list<int>   $path   the ids of the ancestor entries, root first
     * @param bool        $hidden whether the location of the entry is invisible
     * @param string|null $scope  the scope (site group) whose folder holds the entry
     *
     * @return TaxonomyEntry|null null when the content has no identifier (it cannot be told from another entry)
     */
    public function create(Content $content, string $taxonomy, array $path, bool $hidden = false, ?string $scope = null): ?TaxonomyEntry
    {
        $mapping = $this->configuration->getFieldMapping($taxonomy);
        $identifier = trim(EntryMarkerFields::valueOf($content)->identifier);
        if ($identifier === '') {
            return null;
        }

        $type = $content->getContentType();
        $descriptions = [];
        if ($type->getFieldDefinition($mapping['description']) !== null) {
            foreach ($content->versionInfo->languageCodes as $language) {
                $text = trim((string) $content->getFieldValue($mapping['description'], $language));
                if ($text !== '') {
                    $descriptions[$language] = $text;
                }
            }
        }

        $imageContentId = null;
        if ($type->getFieldDefinition($mapping['image']) !== null) {
            $image = $content->getFieldValue($mapping['image']);
            $id = $image instanceof ImageAssetValue ? $image->destinationContentId : null;
            $imageContentId = $id !== null && (int) $id > 0 ? (int) $id : null;
        }

        return new TaxonomyEntry(
            $content->id,
            $taxonomy,
            $identifier,
            array_map(strval(...), $content->versionInfo->getNames()),
            $content->contentInfo->mainLanguageCode,
            $path === [] ? null : $path[array_key_last($path)],
            \count($path) + 1,
            $path,
            $content->contentInfo->remoteId,
            $descriptions,
            $imageContentId,
            $hidden,
            $scope,
        );
    }
}
