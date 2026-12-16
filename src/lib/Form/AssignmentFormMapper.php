<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\ContentForms\Data\Content\ContentCreateData;
use Ibexa\ContentForms\Data\Content\ContentUpdateData;
use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\ContentForms\FieldType\FieldValueFormMapperInterface;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Symfony\Component\Form\FormInterface;

/** The field in the content edit form: a choice among the entries of the taxonomy of the field. @internal */
final readonly class AssignmentFormMapper implements FieldValueFormMapperInterface
{
    public function __construct(private ?ContentScope $contentScope = null)
    {
    }

    public function mapFieldValueForm(FormInterface $fieldForm, FieldData $data): void
    {
        $fieldDefinition = $data->getFieldDefinition();
        $settings = $fieldDefinition->getFieldSettings();

        $scopes = $this->scopesOfForm($fieldForm, (string) ($settings['taxonomy'] ?? ''));
        $fieldForm->add(
            $fieldForm->getConfig()->getFormFactory()->createBuilder()
                ->create('value', EntryChoiceType::class, [
                    'taxonomy' => (string) ($settings['taxonomy'] ?? ''),
                    'scope' => $scopes[0] ?? null,
                    'scopes' => $scopes,
                    'rootEntryId' => (int) ($settings['rootEntryId'] ?? 0),
                    'maxEntries' => (int) ($settings['maxEntries'] ?? 0),
                    'languageCode' => $fieldForm->getConfig()->getOption('languageCode'),
                    'multiple' => (int) ($settings['maxEntries'] ?? 0) !== 1,
                    'required' => $fieldDefinition->isRequired,
                    'label' => $fieldDefinition->getName(),
                ])
                ->setAutoInitialize(false)
                ->getForm()
        );
    }

    /**
     * The sites of the content the form is for (made below locations, or edited), the one of its main location first: their entries are
     * the ones offered. A content has one site, but may have a location in several.
     *
     * @return list<string>
     */
    private function scopesOfForm(FormInterface $fieldForm, string $taxonomy): array
    {
        $data = $fieldForm->getRoot()->getData();
        if ($this->contentScope === null || $taxonomy === '') {
            return [];
        }
        if ($data instanceof ContentCreateData) {
            return $this->contentScope->scopesOfLocationIds($taxonomy, array_values(array_map(static fn ($struct): int => $struct->parentLocationId, $data->getLocationStructs())));
        }
        if ($data instanceof ContentUpdateData) {
            return $this->contentScope->scopesOfContent($taxonomy, $data->getContentDraft()->contentInfo);
        }

        return [];
    }
}
