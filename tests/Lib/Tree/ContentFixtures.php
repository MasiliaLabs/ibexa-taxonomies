<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Core\FieldType\TextLine\Value as TextLine;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;

/** Builds real Ibexa value objects (they have no behaviour to fake) for the tests of the entry reader. */
final class ContentFixtures
{
    /**
     * @param array<string, string>                       $names
     * @param array<string, array<string, string>|string> $fields the text of each field, or the text per language
     */
    public static function content(int $id, string $identifier, array $names, array $fields = [], string $main = 'eng-GB', ?string $remoteId = null): Content
    {
        // The identifier is in the marker field of the type.
        $definitions = [new FieldDefinition(['identifier' => 'taxonomy_entry', 'fieldTypeIdentifier' => 'masilia_taxonomy_entry']), new FieldDefinition(['identifier' => 'name', 'fieldTypeIdentifier' => 'ibexa_string'])];
        $internal = [new Field(['id' => 1, 'fieldDefIdentifier' => 'taxonomy_entry', 'languageCode' => $main, 'value' => new EntryMarkerValue($identifier)])];
        foreach ($fields as $field => $text) {
            $definitions[] = new FieldDefinition(['identifier' => $field, 'fieldTypeIdentifier' => 'ibexa_string']);
            foreach (\is_array($text) ? $text : [$main => $text] as $language => $value) {
                $internal[] = new Field(['id' => 2, 'fieldDefIdentifier' => $field, 'languageCode' => $language, 'value' => new TextLine($value)]);
            }
        }

        return new Content([
            'versionInfo' => new VersionInfo([
                'names' => $names,
                'languageCodes' => array_keys($names),
                'contentInfo' => new ContentInfo(['id' => $id, 'mainLanguageCode' => $main, 'remoteId' => $remoteId ?? 'remote-'.$id]),
            ]),
            'contentType' => new ContentType(['identifier' => 'taxonomy_entry_tags', 'fieldDefinitions' => new \Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection($definitions)]),
            'internalFields' => $internal,
        ]);
    }
}
