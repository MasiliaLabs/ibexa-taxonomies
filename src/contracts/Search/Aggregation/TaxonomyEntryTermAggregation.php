<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Search\Aggregation;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Aggregation\Field\AbstractFieldTermAggregation;

/**
 * Counts the contents by the taxonomy entries a taxonomy field gives them: one bucket per entry id, the result keys are TaxonomyEntry
 * objects. Built for one field of one content type, like the other field aggregations:
 *
 *     new TaxonomyEntryTermAggregation('tags', 'article', 'taxonomy_tags')
 *
 * Needs the Solr search engine (the legacy engine has no aggregations).
 */
final class TaxonomyEntryTermAggregation extends AbstractFieldTermAggregation
{
}
