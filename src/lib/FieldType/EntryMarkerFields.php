<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;

/**
 * Finds the marker field of an entry type, whatever its identifier is in the type, and reads the value of an entry from it.
 *
 * @internal
 */
final class EntryMarkerFields
{
    /** The identifier of the marker field of the type, or null when the type has none. */
    public static function fieldIdentifier(ContentType $type): ?string
    {
        foreach ($type->getFieldDefinitionsOfType(EntryMarkerType::IDENTIFIER) as $definition) {
            return $definition->identifier;
        }

        return null;
    }

    /** The data of the entry: empty (no identifier) when the type has no marker or the content has no value in it yet. */
    public static function valueOf(Content $content): EntryMarkerValue
    {
        $field = self::fieldIdentifier($content->getContentType());
        $value = $field === null ? null : $content->getFieldValue($field);

        return $value instanceof EntryMarkerValue ? $value : new EntryMarkerValue();
    }
}
