<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Event;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Symfony\Contracts\EventDispatcher\Event;

final class BeforeCreateEntryEvent extends Event
{
    public function __construct(public TaxonomyEntryCreateStruct $struct)
    {
    }
}
