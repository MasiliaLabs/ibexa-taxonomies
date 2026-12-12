<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The data of an entry in the content form: its identifier (unique in the taxonomy) and its parent, chosen among the entries of the
 * taxonomy in tree order, indented by level. Choosing another parent and publishing moves the entry in the tree.
 *
 * @internal
 */
final class EntryMarkerFormType extends AbstractType
{
    /** @var array<int, string> the indented label of each entry, by id (two entries may have the same name) */
    private array $labels = [];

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
            ])
            ->add('parentId', ChoiceType::class, [
                'label' => $this->translator->trans('entry_marker.parent', [], 'masilia_ibexa_taxonomies'),
                'required' => false,
                'error_bubbling' => false,
                'choices' => $this->choices((string) $options['taxonomy']),
                'choice_label' => fn (int $id): string => $this->labels[$id] ?? (string) $id,
                'placeholder' => $this->translator->trans('entry_marker.no_parent', [], 'masilia_ibexa_taxonomies'),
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
            'taxonomy' => '',
            'languageCode' => null,
        ]);
        $resolver->setAllowedTypes('taxonomy', 'string');
    }

    public function getBlockPrefix(): string
    {
        return 'masilia_taxonomy_entry_marker';
    }

    /** @return list<int> the entry ids in tree order */
    private function choices(string $taxonomy): array
    {
        if ($taxonomy === '') {
            return [];
        }
        $choices = [];
        foreach ($this->entries->all($taxonomy, true) as $entry) {
            $this->labels[$entry->id] = str_repeat('– ', $entry->level - 1).$entry->getName();
            $choices[] = $entry->id;
        }

        return $choices;
    }
}
