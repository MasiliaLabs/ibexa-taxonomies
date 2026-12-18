<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Closure;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaSites\SiteReader;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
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
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The choice of the entries of a taxonomy in the content form: the tree, flattened, each level indented. Hidden entries are listed too,
 * marked, so that a content tagged with one keeps it when the form is saved (a missing option would drop it silently).
 *
 * @internal
 */
final class EntryChoiceType extends AbstractType
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly TranslatorInterface $translator,
        private readonly ConfigResolverInterface $configResolver,
        private readonly ?SiteReader $sites = null,
        private readonly ?TaxonomyConfigurationInterface $configuration = null,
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
        // The site (scope) whose entries are offered, of a taxonomy that has entries per site: the one of the content edited, else the one of the siteaccess (null).
        $resolver->setDefault('scope', null);
        $resolver->setAllowedTypes('scope', ['null', 'string']);
        // The sites of a content that has a location in several: it may carry the entries of each (the first is `scope`).
        $resolver->setDefault('scopes', []);
        $resolver->setAllowedTypes('scopes', 'array');
        // The most entries the field takes (0: no limit): the picker of the edit form stops there.
        $resolver->setDefault('maxEntries', 0);
        $resolver->setAllowedTypes('maxEntries', 'int');
        // Whether the "Add an entry" action may show (not on the parent field of an entry).
        $resolver->setDefault('allowCreate', true);
        $resolver->setAllowedTypes('allowCreate', 'bool');
        // Entries the choice leaves out (for the parent of an entry: the entry itself and what is below it).
        $resolver->setDefault('excluded', []);
        $resolver->setAllowedTypes('excluded', 'array');
        // Who may not assign (masilia_taxonomy/assign) sees the entries of the content but cannot change them.
        $resolver->setDefault('disabled', fn (Options $options): bool => !$this->authorization->isGranted(new Attribute('masilia_taxonomy', 'assign')));
        $resolver->setDefault('entries', fn (Options $options): array => $options['taxonomy'] === '' ? [] : array_values(array_filter($this->entriesOf($options), static fn (TaxonomyEntry $entry): bool => $entry->isWithin($options['rootEntryId']) && !\in_array($entry->id, $options['excluded'], true))));
        $resolver->setDefault('choices', static fn (Options $options): array => array_map(static fn (TaxonomyEntry $entry): int => $entry->id, $options['entries']));
        $resolver->setDefault('choice_label', function (Options $options): Closure {
            $labels = [];
            $hidden = $this->translator->trans('edit_form.hidden', [], 'masilia_ibexa_taxonomies');
            // The entries of several sites in one list: each says its site.
            $several = \count($this->scopesOf($options)) > 1;
            foreach ($options['entries'] as $entry) {
                $labels[$entry->id] = str_repeat('— ', $entry->level > 1 ? $entry->level - 1 : 0).$entry->getName($options['languageCode'])
                    .($entry->hidden ? ' ('.$hidden.')' : '').($several && $entry->scope !== null ? ' ['.$this->siteLabel($entry->scope).']' : '');
            }

            return static fn (int $id): string => $labels[$id] ?? (string) $id;
        });
    }

    /**
     * @param Options|array<string, mixed> $options
     *
     * @return list<?string> the sites whose entries are offered: those of the content, else the one asked, else (null) the service's choice
     */
    private function scopesOf(Options|array $options): array
    {
        return $options['scopes'] !== [] ? array_values($options['scopes']) : [$options['scope']];
    }

    /**
     * @param Options|array<string, mixed> $options
     *
     * @return list<TaxonomyEntry>
     */
    private function entriesOf(Options|array $options): array
    {
        $entries = [];
        foreach ($this->scopesOf($options) as $scope) {
            array_push($entries, ...$this->taxonomies->loadAllEntries($options['taxonomy'], 0, null, true, $scope));
        }

        return $entries;
    }

    private function siteLabel(string $scope): string
    {
        return $this->sites?->find($scope)->name ?? $scope;
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        // What the "Add entry" script of the edit form needs: where to create (taxonomy, under which entry), in which language, and
        // whether this user may (masilia_taxonomy/manage).
        $view->vars['taxonomy'] = $options['taxonomy'];
        $view->vars['root_entry_id'] = $options['rootEntryId'];
        $view->vars['scope'] = $options['scope'];
        // More than one site: the picker of the field has a switch between them.
        $scopes = array_values(array_filter($this->scopesOf($options), \is_string(...)));
        $view->vars['sites'] = \count($scopes) > 1 ? array_map(fn (string $scope): array => ['scope' => $scope, 'label' => $this->siteLabel($scope)], $scopes) : [];
        // The content type of the entries, for their icon in the picker.
        $view->vars['content_type'] = $options['taxonomy'] !== '' && $this->configuration?->hasEntryType($options['taxonomy']) === true ? $this->configuration->getContentType($options['taxonomy']) : '';
        $view->vars['max_entries'] = $options['maxEntries'];
        $view->vars['language_code'] = $options['languageCode'];
        // The "Suggest" button: the entries are indexed with vectors (masilia_taxonomy.search.index_embeddings), and the user may assign.
        $view->vars['can_suggest'] = $options['taxonomy'] !== '' && $this->configResolver->getParameter('masilia_taxonomy.search.index_embeddings') === true && $this->authorization->isGranted(new Attribute('masilia_taxonomy', 'assign'));
        $view->vars['suggest_field_types'] = array_values((array) $this->configResolver->getParameter('masilia_taxonomy.suggestions.field_types'));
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
