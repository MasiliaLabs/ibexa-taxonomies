<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Core\FieldType\Value as BaseValue;

/** The value of the marker field: none. The field says what its content type is, not what a content holds. */
final class EntryMarkerValue extends BaseValue
{
    public function __toString(): string
    {
        return '';
    }
}
