<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\ContentForms\Data\Content\ContentCreateData;
use Ibexa\ContentForms\Data\Content\ContentUpdateData;
use Ibexa\ContentForms\Form\Type\Content\ContentEditType;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerFields;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/**
 * Marks the content form of a taxonomy entry (create or edit) with the fields that carry its name and its identifier (the marker field), in
 * `data-masilia-entry`: the script of the admin fills the identifier from the name while the editor has not typed one (the form of any
 * other content is left alone).
 *
 * @internal
 */
final class EntryFormMarkerExtension extends AbstractTypeExtension
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [ContentEditType::class];
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $data = $form->getData();
        $type = match (true) {
            $data instanceof ContentCreateData => $data->contentType,
            $data instanceof ContentUpdateData => $data->getContentDraft()->getContentType(),
            default => null,
        };
        if ($type === null) {
            return;
        }
        $taxonomy = $this->configuration->getTaxonomyOfContentType($type->identifier);
        if ($taxonomy === null) {
            return;
        }

        $mapping = $this->configuration->getFieldMapping($taxonomy);
        $view->vars['attr']['data-masilia-entry'] = json_encode(
            ['identifier' => EntryMarkerFields::fieldIdentifier($type), 'name' => $mapping['name'], 'create' => $data instanceof ContentCreateData],
            JSON_THROW_ON_ERROR,
        );
    }
}
