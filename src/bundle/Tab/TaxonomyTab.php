<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Tab;

use Ibexa\AdminUi\UI\Service\ContentTypeIconResolver;
use Ibexa\Contracts\AdminUi\Tab\AbstractEventDispatchingTab;
use Ibexa\Contracts\AdminUi\Tab\ConditionalTabInterface;
use Ibexa\Contracts\AdminUi\Tab\OrderedTabInterface;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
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
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentService $contentService,
        private readonly ContentTypeIconResolver $icons,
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
            $taxonomy = (string) ($definition->getFieldSettings()['taxonomy'] ?? '');
            $groups[] = [
                'name' => $definition->getName() ?? $definition->identifier,
                'taxonomy' => $taxonomy,
                'label' => $this->configuration->hasTaxonomy($taxonomy) ? $this->configuration->getLabel($taxonomy) : $taxonomy,
                'count' => $this->translator->trans('tab.count', ['%count%' => \count($entries)], 'masilia_ibexa_taxonomies'),
                'icon' => $this->configuration->hasEntryType($taxonomy) ? $this->icons->getContentTypeIcon($this->configuration->getContentType($taxonomy)) : null,
                'entries' => array_map($this->describe(...), $entries),
            ];
        }

        return array_replace($contextParameters, ['taxonomy_groups' => $groups]);
    }

    /**
     * What the template prints of an entry: its name, the names of the entries above it, and where to open it (its main location, when the
     * user may read it: else the entry is shown without a link).
     *
     * @return array{name: string, ancestors: list<string>, contentId: int, locationId: int|null}
     */
    private function describe(TaxonomyEntry $entry): array
    {
        try {
            $locationId = $this->contentService->loadContentInfo($entry->id)->mainLocationId;
        } catch (NotFoundException|UnauthorizedException) {
            $locationId = null;
        }

        return [
            'name' => $entry->getName(),
            'ancestors' => array_map(static fn (TaxonomyEntry $ancestor): string => $ancestor->getName(), \array_slice($this->taxonomies->getPath($entry), 0, -1)),
            'contentId' => $entry->id,
            'locationId' => $locationId,
        ];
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
