<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Core\FieldType\Value as BaseValue;

/** The entries given to a content through a taxonomy field: their ids, in the order the editor chose. */
final class Value extends BaseValue
{
    /** @var list<int> */
    public array $entryIds = [];

    /** @param array<mixed> $entryIds */
    public function __construct(array $entryIds = [])
    {
        parent::__construct();
        $this->entryIds = array_values(array_unique(array_map(intval(...), $entryIds)));
    }

    public function __toString(): string
    {
        return implode(',', $this->entryIds);
    }
}
