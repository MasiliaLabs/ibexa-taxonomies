<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Validator;

use Symfony\Component\Validator\Constraint;

/** The parent of an entry is of its taxonomy and is not the entry itself or something below it. @internal */
final class ValidEntryParent extends Constraint
{
    public string $message = 'An entry cannot go under itself or under something below it.';

    public ?string $taxonomy = null;

    /** The content being edited (null when it is created). */
    public ?int $contentId = null;

    public function validatedBy(): string
    {
        return ValidEntryParentValidator::class;
    }
}
