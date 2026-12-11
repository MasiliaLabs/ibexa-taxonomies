<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Values;

/** What a call on several entries or contents did: the ids done, and the reason for each one left alone. @internal */
final readonly class TaxonomyEntryBulkResult
{
    /**
     * @param list<int>          $done
     * @param array<int, string> $skipped
     */
    public function __construct(public array $done, public array $skipped)
    {
    }
}
