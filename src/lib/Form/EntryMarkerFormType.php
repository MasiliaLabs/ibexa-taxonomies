<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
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
        private readonly EntryReader $entries,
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

    /** The parent is shown, not edited: its names from the root down, or nothing at the top level. */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $data = $form->getData();
        $parent = $data instanceof EntryMarkerValue && $data->parentId !== null ? $this->entries->find($data->parentId) : null;
        $names = [];
        if ($parent !== null) {
            $ancestors = $this->entries->findMany($parent->path);
            foreach ($parent->path as $id) {
                if (isset($ancestors[$id])) {
                    $names[] = $ancestors[$id]->getName();
                }
            }
            $names[] = $parent->getName();
        }
        $view->vars['parent_path'] = $names;
        $view->vars['parent_label'] = $this->translator->trans('entry_marker.parent', [], 'masilia_ibexa_taxonomies');
        $view->vars['no_parent'] = $this->translator->trans('entry_marker.no_parent', [], 'masilia_ibexa_taxonomies');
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
