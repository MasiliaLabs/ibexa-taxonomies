<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Tab;

use Ibexa\Contracts\AdminUi\Tab\AbstractEventDispatchingTab;
use Ibexa\Contracts\AdminUi\Tab\ConditionalTabInterface;
use Ibexa\Contracts\AdminUi\Tab\OrderedTabInterface;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * A tab of the content view that shows the taxonomy entries a content has, field by field. Only for contents that have such a field.
 *
 * @internal
 */
final class TaxonomyTab extends AbstractEventDispatchingTab implements OrderedTabInterface, ConditionalTabInterface
{
    public function __construct(
        Environment $twig,
        TranslatorInterface $translator,
        EventDispatcherInterface $eventDispatcher,
        private readonly ContentTypeService $contentTypeService,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
    ) {
        parent::__construct($twig, $translator, $eventDispatcher);
    }

    public function getIdentifier(): string
    {
        return 'masilia-taxonomy';
    }

    public function getName(): string
    {
        return $this->translator->trans('tab.name', [], 'masilia_ibexa_taxonomies');
    }

    public function getOrder(): int
    {
        return 450;
    }

    public function evaluate(array $parameters): bool
    {
        $content = $parameters['content'] ?? null;

        return $content instanceof Content && $this->fields($content) !== [];
    }

    public function getTemplate(): string
    {
        return '@ibexadesign/tab/taxonomy.html.twig';
    }

    /** @param array<string, mixed> $contextParameters
     *
     * @return array<string, mixed>
     */
    public function getTemplateParameters(array $contextParameters = []): array
    {
        $content = $contextParameters['content'];
        \assert($content instanceof Content);
        $versionNo = $content->getVersionInfo()->versionNo;

        $groups = [];
        foreach ($this->fields($content) as $definition) {
            $field = $content->getField($definition->identifier);
            if ($field === null) {
                continue;
            }
            $entries = $this->assignments->loadEntriesOf($content->id, $versionNo, $this->fieldId($content, $definition->identifier));
            $groups[] = [
                'name' => $definition->getName() ?? $definition->identifier,
                'taxonomy' => (string) ($definition->getFieldSettings()['taxonomy'] ?? ''),
                'entries' => $entries,
            ];
        }

        return array_replace($contextParameters, ['taxonomy_groups' => $groups]);
    }

    /** @return list<\Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition> */
    private function fields(Content $content): array
    {
        $type = $this->contentTypeService->loadContentType($content->contentInfo->contentTypeId);

        return array_values(array_filter(
            iterator_to_array($type->getFieldDefinitions()),
            static fn ($definition): bool => \in_array($definition->fieldTypeIdentifier, [AssignmentType::IDENTIFIER], true),
        ));
    }

    private function fieldId(Content $content, string $identifier): int
    {
        return (int) $content->getField($identifier)?->id;
    }
}
