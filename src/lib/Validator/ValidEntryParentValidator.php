<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Validator;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/** @internal */
final class ValidEntryParentValidator extends ConstraintValidator
{
    public function __construct(private readonly EntryGateway $entries)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidEntryParent) {
            throw new UnexpectedTypeException($constraint, ValidEntryParent::class);
        }
        if (!$value instanceof FieldData || !$value->value instanceof Value || $constraint->contentId === null) {
            return;
        }
        $parentId = $value->value->entryIds[0] ?? null;
        $entry = $this->entries->findByContentId($constraint->contentId);
        if ($parentId === null || $entry === null) {
            return;
        }
        $parent = $this->entries->findById($parentId);
        if ($parent !== null && ($parent->id === $entry->id || \in_array($entry->id, $parent->path, true))) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
