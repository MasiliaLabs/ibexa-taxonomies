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
        // Who may not assign (masilia_taxonomy/assign) sees the entries of the content but cannot change them.
        $resolver->setDefault('disabled', fn (Options $options): bool => !$this->authorization->isGranted(new Attribute('masilia_taxonomy', 'assign')));
        $resolver->setDefault('entries', fn (Options $options): array => $options['taxonomy'] === '' ? [] : $this->taxonomies->loadAllEntries($options['taxonomy']));
        $resolver->setDefault('choices', static fn (Options $options): array => array_map(static fn (TaxonomyEntry $entry): int => $entry->id, $options['entries']));
        $resolver->setDefault('choice_label', static function (Options $options): \Closure {
            $labels = [];
            foreach ($options['entries'] as $entry) {
                $labels[$entry->id] = str_repeat('— ', max(0, $entry->level - 1)).$entry->getName($options['languageCode']);
            }

            return static fn (int $id): string => $labels[$id] ?? (string) $id;
        });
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
