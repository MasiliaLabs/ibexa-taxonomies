<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Parser;

use Ibexa\Contracts\Rest\Input\ParsingDispatcher;
use Ibexa\Rest\Input\BaseParser;

/** The body of a move: { "TaxonomyEntryMove": { "parentId": 12 } }, or "parentId": null to put the entry at the top. @internal */
final class TaxonomyEntryMoveParser extends BaseParser
{
    public const string MEDIA_TYPE = 'application/vnd.masilia.api.TaxonomyEntryMove';

    /**
     * @param array<mixed> $data
     *
     * @return array{parentId: int|null}
     */
    public function parse(array $data, ParsingDispatcher $parsingDispatcher): array
    {
        return ['parentId' => isset($data['parentId']) ? (int) $data['parentId'] : null];
    }
}
