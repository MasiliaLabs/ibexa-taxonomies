<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Validator;

use Symfony\Component\Validator\Constraint;

/** The identifier of an entry is free in its taxonomy. @internal */
final class UniqueEntryIdentifier extends Constraint
{
    public string $message = 'An entry with the identifier "{{ identifier }}" already exists in the taxonomy "{{ taxonomy }}".';

    public ?string $taxonomy = null;

    public function validatedBy(): string
    {
        return UniqueEntryIdentifierValidator::class;
    }
}
