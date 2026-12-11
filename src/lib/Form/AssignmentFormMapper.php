<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\ContentForms\FieldType\FieldValueFormMapperInterface;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Symfony\Component\Form\FormInterface;

/** The field in the content edit form: a choice among the entries of the taxonomy of the field. @internal */
final class AssignmentFormMapper implements FieldValueFormMapperInterface
{
    public function mapFieldValueForm(FormInterface $fieldForm, FieldData $data): void
    {
        $fieldDefinition = $data->getFieldDefinition();
        $settings = $fieldDefinition->getFieldSettings();

        $fieldForm->add(
            $fieldForm->getConfig()->getFormFactory()->createBuilder()
                ->create('value', EntryChoiceType::class, [
                    'taxonomy' => (string) ($settings['taxonomy'] ?? ''),
                    'rootEntryId' => (int) ($settings['rootEntryId'] ?? 0),
                    'maxEntries' => (int) ($settings['maxEntries'] ?? 0),
                    'languageCode' => $fieldForm->getConfig()->getOption('languageCode'),
                    'multiple' => (int) ($settings['maxEntries'] ?? 0) !== 1,
                    'required' => $fieldDefinition->isRequired,
                    'label' => $fieldDefinition->getName(),
                ])
                ->setAutoInitialize(false)
                ->getForm()
        );
    }
}
