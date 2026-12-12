<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\ContentForms\FieldType\FieldValueFormMapperInterface;
use Symfony\Component\Form\FormInterface;

/** The marker in the content edit form: the identifier and the parent of the entry. @internal */
final class EntryMarkerFormMapper implements FieldValueFormMapperInterface
{
    public function mapFieldValueForm(FormInterface $fieldForm, FieldData $data): void
    {
        $fieldDefinition = $data->getFieldDefinition();

        $fieldForm->add(
            $fieldForm->getConfig()->getFormFactory()->createBuilder()
                ->create('value', EntryMarkerFormType::class, [
                    'taxonomy' => (string) ($fieldDefinition->getFieldSettings()['taxonomy'] ?? ''),
                    'languageCode' => $fieldForm->getConfig()->getOption('languageCode'),
                    'required' => $fieldDefinition->isRequired,
                    'label' => $fieldDefinition->getName(),
                ])
                ->setAutoInitialize(false)
                ->getForm()
        );
    }
}
