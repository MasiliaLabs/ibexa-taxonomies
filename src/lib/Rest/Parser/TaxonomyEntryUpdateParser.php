<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Parser;

use Ibexa\Contracts\Rest\Exceptions\Parser as ParserException;
use Ibexa\Contracts\Rest\Input\ParsingDispatcher;
use Ibexa\Rest\Input\BaseParser;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;

/**
 * The body of a change to an entry: { "TaxonomyEntryUpdate": { "identifier", "names": {"eng-GB": "…"}, "descriptions": {…}, "imageContentId" } }.
 * What is left out is left as it is; "names" and "descriptions" replace all of theirs, and an "imageContentId" of 0 takes the image off.
 *
 * @internal
 */
final class TaxonomyEntryUpdateParser extends BaseParser
{
    public const string MEDIA_TYPE = 'application/vnd.masilia.api.TaxonomyEntryUpdate';

    /** @param array<mixed> $data */
    public function parse(array $data, ParsingDispatcher $parsingDispatcher): TaxonomyEntryUpdateStruct
    {
        if (isset($data['identifier']) && !\is_string($data['identifier'])) {
            throw new ParserException("'identifier' must be a string.");
        }
        foreach (['names', 'descriptions'] as $texts) {
            if (isset($data[$texts]) && !\is_array($data[$texts])) {
                throw new ParserException(sprintf("'%s' must be an object of texts by language code.", $texts));
            }
        }

        return new TaxonomyEntryUpdateStruct(
            $data['identifier'] ?? null,
            isset($data['names']) ? $this->texts($data['names']) : null,
            isset($data['descriptions']) ? $this->texts($data['descriptions']) : null,
            isset($data['imageContentId']) ? (int) $data['imageContentId'] : null,
        );
    }

    /**
     * @param array<mixed> $texts
     *
     * @return array<string, string>
     */
    private function texts(array $texts): array
    {
        $result = [];
        foreach ($texts as $language => $text) {
            if (\is_string($language) && \is_string($text)) {
                $result[$language] = $text;
            }
        }

        return $result;
    }
}
