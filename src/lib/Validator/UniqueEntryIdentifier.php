<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Validator;

use Symfony\Component\Validator\Constraint;

/** The identifier of an entry is free in its taxonomy. @internal */
final class UniqueEntryIdentifier extends Constraint
{
    public string $message = 'An entry with the identifier "{{ identifier }}" already exists in the taxonomy "{{ taxonomy }}".';

    public ?string $taxonomy = null;

    /** The scope (site) the entry is in: the identifier is free in this scope, not in the taxonomy. */
    public ?string $scope = null;

    public function validatedBy(): string
    {
        return UniqueEntryIdentifierValidator::class;
    }
}
