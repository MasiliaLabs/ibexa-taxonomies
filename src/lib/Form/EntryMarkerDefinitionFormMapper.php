<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\AdminUi\FieldType\FieldDefinitionFormMapperInterface;
use Ibexa\AdminUi\Form\Data\FieldDefinitionData;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;

/** The setting of the marker field in the content type editor: which taxonomy the contents of the type are the entries of. @internal */
final readonly class EntryMarkerDefinitionFormMapper implements FieldDefinitionFormMapperInterface
{
    public function __construct(private TaxonomyConfigurationInterface $configuration)
    {
    }

    public function mapFieldDefinitionForm(FormInterface $fieldDefinitionForm, FieldDefinitionData $data): void
    {
        $choices = [];
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            $choices[$this->configuration->getLabel($taxonomy)] = $taxonomy;
        }

        $fieldDefinitionForm->add('taxonomy', ChoiceType::class, [
            'choices' => $choices,
            'required' => true,
            'property_path' => 'fieldSettings[taxonomy]',
            'label' => 'field_definition.entry_taxonomy',
            'translation_domain' => 'masilia_ibexa_taxonomies',
            'disabled' => $data->contentTypeData->languageCode !== $data->contentTypeData->mainLanguageCode,
        ]);
    }
}
