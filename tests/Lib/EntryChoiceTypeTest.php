<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Masilia\IbexaTaxonomies\Form\EntryChoiceType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** What the field picker of the content form reads from the form view (see masilia_taxonomy.html.twig). */
final class EntryChoiceTypeTest extends TestCase
{
    /** @var list<?string> the scope the picker asked the service for */
    private array $asked = [];

    /** @param array<string, mixed> $options */
    private function view(array $options, bool $granted = true, bool $embeddings = false, ?TaxonomyConfigurationInterface $configuration = null): \Symfony\Component\Form\FormView
    {
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn($granted);
        $translator = $this->createStub(TranslatorInterface::class);
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => $name === 'masilia_taxonomy.search.index_embeddings' ? $embeddings : ['ibexa_string', 'ibexa_text']);
        $taxonomies = $this->createStub(TaxonomyServiceInterface::class);
        $taxonomies->method('loadAllEntries')->willReturnCallback(function (string $taxonomy, int $offset = 0, ?int $limit = null, bool $hidden = false, ?string $scope = null): array {
            $this->asked[] = $scope;

            return [];
        });

        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new PreloadedExtension([new EntryChoiceType($taxonomies, $authorization, $translator, $config, null, $configuration)], []))
            ->getFormFactory();

        return $factory->create(EntryChoiceType::class, new Value([]), $options + ['taxonomy' => 'tags'])->createView();
    }

    public function testTheViewCarriesWhatThePickerNeeds(): void
    {
        $view = $this->view(['rootEntryId' => 12, 'maxEntries' => 3, 'languageCode' => 'fre-FR', 'multiple' => true]);

        self::assertSame('tags', $view->vars['taxonomy']);
        self::assertSame(12, $view->vars['root_entry_id']);
        self::assertSame(3, $view->vars['max_entries']);
        self::assertSame('fre-FR', $view->vars['language_code']);
        self::assertTrue($view->vars['can_create']);
    }

    public function testTheViewCarriesTheContentTypeOfTheEntriesForTheirIcon(): void
    {
        $configuration = $this->createStub(TaxonomyConfigurationInterface::class);
        $configuration->method('hasEntryType')->willReturn(true);
        $configuration->method('getContentType')->willReturn('taxonomy_entry_tags');

        self::assertSame('taxonomy_entry_tags', $this->view([], configuration: $configuration)->vars['content_type']);
        self::assertSame('', $this->view([])->vars['content_type'], 'no configuration: no type, the picker draws the icon of a file');
    }

    public function testThePickerOffersTheEntriesOfTheSiteOfTheContent(): void
    {
        $view = $this->view(['scope' => 'mattcch_group']);

        self::assertSame(['mattcch_group'], $this->asked);
        self::assertSame('mattcch_group', $view->vars['scope'], 'the script of the field asks the tree for that site');
        $this->asked = [];
        self::assertNull($this->view([])->vars['scope']);
        self::assertSame([null], $this->asked, 'no site: the service uses the one of the siteaccess');
    }

    public function testWhoMayNotManageCannotAddAndWhoMayNotAssignCannotChange(): void
    {
        $view = $this->view(['multiple' => true], false);

        self::assertFalse($view->vars['can_create']);
        self::assertTrue($view->vars['disabled']);
        self::assertSame(0, $view->vars['max_entries']);
    }

    public function testTheFieldOfAParentTakesNoNewEntry(): void
    {
        self::assertFalse($this->view(['allowCreate' => false, 'multiple' => false])->vars['can_create']);
    }

    public function testTheSuggestButtonNeedsTheVectorsAndTheRightToAssign(): void
    {
        self::assertFalse($this->view([])->vars['can_suggest'], 'no vectors in the index');
        self::assertFalse($this->view([], false, true)->vars['can_suggest'], 'no right to assign');

        $view = $this->view([], true, true);
        self::assertTrue($view->vars['can_suggest']);
        self::assertSame(['ibexa_string', 'ibexa_text'], $view->vars['suggest_field_types']);
    }
}
