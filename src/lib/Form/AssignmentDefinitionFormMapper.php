<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\AdminUi\FieldType\FieldDefinitionFormMapperInterface;
use Ibexa\AdminUi\Form\Data\FieldDefinitionData;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormInterface;

/** The settings of the field in the content type editor: which taxonomy, and (several entries) how many at most. @internal */
final class AssignmentDefinitionFormMapper implements FieldDefinitionFormMapperInterface
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
    ) {
    }

    public function mapFieldDefinitionForm(FormInterface $fieldDefinitionForm, FieldDefinitionData $data): void
    {
        $isTranslation = $data->contentTypeData->languageCode !== $data->contentTypeData->mainLanguageCode;

        $choices = [];
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            $choices[$this->configuration->getLabel($taxonomy)] = $taxonomy;
        }

        $fieldDefinitionForm->add('taxonomy', ChoiceType::class, [
            'choices' => $choices,
            'required' => true,
            'property_path' => 'fieldSettings[taxonomy]',
            'label' => 'field_definition.taxonomy',
            'translation_domain' => 'masilia_ibexa_taxonomies',
            'disabled' => $isTranslation,
        ]);

        $fieldDefinitionForm->add('maxEntries', IntegerType::class, [
            'required' => false,
            'empty_data' => '0',
            'property_path' => 'fieldSettings[maxEntries]',
            'label' => 'field_definition.max_entries',
            'translation_domain' => 'masilia_ibexa_taxonomies',
            'disabled' => $isTranslation,
            'attr' => ['min' => 0],
        ]);
    }
}
