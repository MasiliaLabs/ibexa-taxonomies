<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Validator;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/** @internal */
final class UniqueEntryIdentifierValidator extends ConstraintValidator
{
    public function __construct(private readonly EntryGateway $entries)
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
        if ($identifier === '' || $identifier === trim((string) ($value->field->value ?? ''))) {
            return;
        }
        if ($this->entries->findByIdentifier($constraint->taxonomy, $identifier) === null) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ identifier }}', $identifier)
            ->setParameter('{{ taxonomy }}', $constraint->taxonomy)
            ->addViolation();
    }
}
