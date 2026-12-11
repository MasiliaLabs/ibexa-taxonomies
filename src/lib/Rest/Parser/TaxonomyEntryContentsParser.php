<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Parser;

use Ibexa\Contracts\Rest\Exceptions\Parser as ParserException;
use Ibexa\Contracts\Rest\Input\ParsingDispatcher;
use Ibexa\Rest\Input\BaseParser;

/** The contents an entry is given to, or taken off: { "TaxonomyEntryContents": { "contentIds": [12, 13] } }. @internal */
final class TaxonomyEntryContentsParser extends BaseParser
{
    public const string MEDIA_TYPE = 'application/vnd.masilia.api.TaxonomyEntryContents';

    /**
     * @param array<mixed> $data
     *
     * @return list<int>
     */
    public function parse(array $data, ParsingDispatcher $parsingDispatcher): array
    {
        if (!isset($data['contentIds']) || !\is_array($data['contentIds']) || $data['contentIds'] === []) {
            throw new ParserException("'contentIds' must be a list of content ids.");
        }

        return array_values(array_unique(array_filter(array_map(intval(...), $data['contentIds']), static fn (int $id): bool => $id > 0)));
    }
}
