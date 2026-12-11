<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search\Solr;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Aggregation;
use Ibexa\Contracts\Solr\ResultExtractor\AggregationResultExtractor\TermAggregationKeyMapper;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;

/**
 * Turns the entry ids of the buckets of a TaxonomyEntryTermAggregation into the entries (keyed by id; an id with no entry is left out).
 *
 * @internal
 */
final readonly class TaxonomyEntryKeyMapper implements TermAggregationKeyMapper
{
    public function __construct(private TaxonomyServiceInterface $taxonomies)
    {
    }

    public function map(Aggregation $aggregation, array $languageFilter, array $keys): array
    {
        $entries = $this->taxonomies->loadEntries(array_values(array_map(intval(...), $keys)));
        $result = [];
        foreach ($keys as $key) {
            foreach ($entries as $entry) {
                if ($entry->id === (int) $key) {
                    $result[$key] = $entry;
                }
            }
        }

        return $result;
    }
}
