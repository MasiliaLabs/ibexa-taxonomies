<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Event;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Symfony\Contracts\EventDispatcher\Event;

final class AfterMoveEntryEvent extends Event
{
    public function __construct(public TaxonomyEntry $entry, public ?TaxonomyEntry $newParent, public TaxonomyEntry $result)
    {
    }
}
