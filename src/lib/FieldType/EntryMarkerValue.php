<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Core\FieldType\Value as BaseValue;

/**
 * The value of the marker field: the identifier of the entry (unique in its taxonomy) and the id of its parent entry, the content id
 * (null at the root). The parent is a copy of what the location tree says: the tree is the truth, the package keeps the copy in step.
 */
final class EntryMarkerValue extends BaseValue
{
    /** What an identifier can be made of: lower case letters, digits, hyphens and underscores. */
    public const string IDENTIFIER_PATTERN = '/^[a-z0-9_-]+$/';

    public function __construct(public string $identifier = '', public ?int $parentId = null)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return $this->identifier;
    }
}
