<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The data of an entry in the content form: its identifier (unique in the taxonomy). The parent held by the marker is not edited here:
 * it is a copy of the location tree, kept by the package; an entry is moved in the tree (Move, drag and drop).
 *
 * @internal
 */
final class EntryMarkerFormType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('identifier', TextType::class, [
                'label' => $this->translator->trans('entry_marker.identifier', [], 'masilia_ibexa_taxonomies'),
                'required' => true,
                'error_bubbling' => false,
                'empty_data' => '',
                'attr' => ['maxlength' => 190, 'autocomplete' => 'off'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EntryMarkerValue::class,
            'empty_data' => static fn (): EntryMarkerValue => new EntryMarkerValue(),
            // An error on the identifier or the parent is shown on the field itself: the admin template compares the origin of an error with the field's form, and a child as origin makes it recurse.
            'error_mapping' => ['identifier' => '.', 'parentId' => '.'],
            'error_bubbling' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'masilia_taxonomy_entry_marker';
    }
}
