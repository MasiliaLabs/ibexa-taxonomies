<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The choice of the entries of a taxonomy in the content form: the tree, flattened, each level indented.
 *
 * @internal
 */
final class EntryChoiceType extends AbstractType
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'masilia_taxonomy_entry_choice';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('taxonomy');
        $resolver->setAllowedTypes('taxonomy', 'string');
        $resolver->setDefault('languageCode', null);
        // The branch the field is limited to: the entry and what is below it (0 = the whole taxonomy).
        $resolver->setDefault('rootEntryId', 0);
        $resolver->setAllowedTypes('rootEntryId', 'int');
        // Whether the "Add an entry" action may show (not on the parent field of an entry).
        $resolver->setDefault('allowCreate', true);
        $resolver->setAllowedTypes('allowCreate', 'bool');
        // Entries the choice leaves out (for the parent of an entry: the entry itself and what is below it).
        $resolver->setDefault('excluded', []);
        $resolver->setAllowedTypes('excluded', 'array');
        // Who may not assign (masilia_taxonomy/assign) sees the entries of the content but cannot change them.
        $resolver->setDefault('disabled', fn (Options $options): bool => !$this->authorization->isGranted(new Attribute('masilia_taxonomy', 'assign')));
        $resolver->setDefault('entries', fn (Options $options): array => $options['taxonomy'] === '' ? [] : array_values(array_filter($this->taxonomies->loadAllEntries($options['taxonomy']), static fn (TaxonomyEntry $entry): bool => $entry->isWithin($options['rootEntryId']) && !\in_array($entry->id, $options['excluded'], true))));
        $resolver->setDefault('choices', static fn (Options $options): array => array_map(static fn (TaxonomyEntry $entry): int => $entry->id, $options['entries']));
        $resolver->setDefault('choice_label', static function (Options $options): \Closure {
            $labels = [];
            foreach ($options['entries'] as $entry) {
                $labels[$entry->id] = str_repeat('— ', max(0, $entry->level - 1)).$entry->getName($options['languageCode']);
            }

            return static fn (int $id): string => $labels[$id] ?? (string) $id;
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        // What the "Add entry" script of the edit form needs: where to create (taxonomy, under which entry), in which language, and
        // whether this user may (masilia_taxonomy/manage).
        $view->vars['taxonomy'] = $options['taxonomy'];
        $view->vars['root_entry_id'] = $options['rootEntryId'];
        $view->vars['language_code'] = $options['languageCode'];
        $view->vars['can_create'] = (bool) $options['allowCreate'] && $options['taxonomy'] !== '' && $this->authorization->isGranted(new Attribute('masilia_taxonomy', 'manage'));
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $multiple = (bool) $options['multiple'];
        $builder->addModelTransformer(new CallbackTransformer(
            static function (mixed $value) use ($multiple): array|int|null {
                $ids = $value instanceof Value ? $value->entryIds : [];

                return $multiple ? $ids : ($ids[0] ?? null);
            },
            static function (mixed $submitted) use ($multiple): Value {
                $ids = $multiple ? (array) $submitted : ($submitted === null || $submitted === '' ? [] : [$submitted]);

                return new Value($ids);
            },
        ));
    }
}
