<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Event;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
use Symfony\Contracts\EventDispatcher\Event;

final class AfterUpdateEntryEvent extends Event
{
    public function __construct(public TaxonomyEntry $entry, public TaxonomyEntryUpdateStruct $struct, public TaxonomyEntry $result)
    {
    }
}
