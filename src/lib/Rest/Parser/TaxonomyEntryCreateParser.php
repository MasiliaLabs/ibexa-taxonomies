<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Parser;

use Ibexa\Contracts\Rest\Exceptions\Parser as ParserException;
use Ibexa\Contracts\Rest\Input\ParsingDispatcher;
use Ibexa\Rest\Input\BaseParser;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;

/**
 * The body of a new entry: { "TaxonomyEntryCreate": { "identifier", "mainLanguageCode", "names": {"eng-GB": "…"}, "parentId", "icon", "color", "descriptions": {"eng-GB": "…"}, "imageContentId" } }.
 * The taxonomy comes from the URL: the struct leaves it empty and the controller fills it.
 *
 * @internal
 */
final class TaxonomyEntryCreateParser extends BaseParser
{
    public const string MEDIA_TYPE = 'application/vnd.masilia.api.TaxonomyEntryCreate';

    /** @param array<mixed> $data */
    public function parse(array $data, ParsingDispatcher $parsingDispatcher): TaxonomyEntryCreateStruct
    {
        foreach (['identifier', 'mainLanguageCode', 'names'] as $required) {
            if (!array_key_exists($required, $data)) {
                throw new ParserException(sprintf("Missing '%s' attribute for TaxonomyEntryCreate.", $required));
            }
        }
        if (!is_string($data['identifier']) || !is_string($data['mainLanguageCode']) || !is_array($data['names'])) {
            throw new ParserException("'identifier' and 'mainLanguageCode' must be strings and 'names' an object of names by language code.");
        }

        $names = [];
        foreach ($data['names'] as $language => $name) {
            if (is_string($language) && is_string($name)) {
                $names[$language] = $name;
            }
        }

        $descriptions = [];
        foreach (\is_array($data['descriptions'] ?? null) ? $data['descriptions'] : [] as $language => $description) {
            if (\is_string($language) && \is_string($description)) {
                $descriptions[$language] = $description;
            }
        }

        return new TaxonomyEntryCreateStruct(
            '',
            $data['identifier'],
            $names,
            $data['mainLanguageCode'],
            isset($data['parentId']) ? (int) $data['parentId'] : null,
            isset($data['icon']) && \is_string($data['icon']) ? $data['icon'] : null,
            isset($data['color']) && \is_string($data['color']) ? $data['color'] : null,
            null,
            $descriptions,
            isset($data['imageContentId']) ? (int) $data['imageContentId'] : null,
        );
    }
}
