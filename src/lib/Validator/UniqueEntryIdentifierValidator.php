<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Validator;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/** @internal */
final class UniqueEntryIdentifierValidator extends ConstraintValidator
{
    public function __construct(private readonly EntryReader $entries)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueEntryIdentifier) {
            throw new UnexpectedTypeException($constraint, UniqueEntryIdentifier::class);
        }
        if (!$value instanceof FieldData || $constraint->taxonomy === null) {
            return;
        }
        $identifier = trim((string) $value->value);
        // Unchanged: the entry being edited has it.
        if ($identifier === '' || $identifier === trim((string) ($value->getField()->value ?? ''))) {
            return;
        }
        if ($this->entries->findInScope($constraint->taxonomy, $identifier, $constraint->scope) === null) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ identifier }}', $identifier)
            ->setParameter('{{ taxonomy }}', $constraint->taxonomy)
            ->addViolation();
    }
}
