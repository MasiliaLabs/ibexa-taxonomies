<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Parser;

use Ibexa\Contracts\Rest\Exceptions\Parser as ParserException;
use Ibexa\Contracts\Rest\Input\ParsingDispatcher;
use Ibexa\Rest\Input\BaseParser;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;

/**
 * The body of a move of several entries: { "TaxonomyEntryBulkMove": { "ids": [3, 4], "parentId": 12 } } (under that entry; null: the top
 * level) or { "ids": [3, 4], "siblingId": 7, "position": "prev" | "next" } (next to that entry, in this order).
 *
 * @internal
 */
final class TaxonomyEntryBulkMoveParser extends BaseParser
{
    public const string MEDIA_TYPE = 'application/vnd.masilia.api.TaxonomyEntryBulkMove';

    /**
     * @param array<mixed> $data
     *
     * @return array{ids: list<int>, parentId: int|null, siblingId: int|null, position: string|null}
     */
    public function parse(array $data, ParsingDispatcher $parsingDispatcher): array
    {
        if (!isset($data['ids']) || !\is_array($data['ids']) || $data['ids'] === []) {
            throw new ParserException("'ids' must be a list of the entries to move.");
        }
        $position = $data['position'] ?? null;
        if (isset($data['siblingId']) && !\in_array($position, [TaxonomyServiceInterface::MOVE_POSITION_PREV, TaxonomyServiceInterface::MOVE_POSITION_NEXT], true)) {
            throw new ParserException("'position' must be 'prev' or 'next' with 'siblingId'.");
        }

        return [
            'ids' => array_values(array_map(intval(...), $data['ids'])),
            'parentId' => isset($data['parentId']) ? (int) $data['parentId'] : null,
            'siblingId' => isset($data['siblingId']) ? (int) $data['siblingId'] : null,
            'position' => isset($data['siblingId']) ? $position : null,
        ];
    }
}
