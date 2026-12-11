<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Event;

use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Symfony\Contracts\EventDispatcher\Event;

/** An entry was put before or after a sibling. */
final class AfterMoveEntryRelativeToSiblingEvent extends Event
{
    /** @param string $position TaxonomyServiceInterface::MOVE_POSITION_PREV or MOVE_POSITION_NEXT */
    public function __construct(public TaxonomyEntry $entry, public TaxonomyEntry $sibling, public string $position, public TaxonomyEntry $result)
    {
    }
}
