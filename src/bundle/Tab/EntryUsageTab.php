<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Tab;

use Ibexa\Contracts\AdminUi\Tab\AbstractEventDispatchingTab;
use Ibexa\Contracts\AdminUi\Tab\ConditionalTabInterface;
use Ibexa\Contracts\AdminUi\Tab\OrderedTabInterface;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * A tab of the location view of an entry: the contents that use it (published, newest versions only), with their number. It takes the
 * place of the "used by" window of the former taxonomy page.
 *
 * @internal
 */
final class EntryUsageTab extends AbstractEventDispatchingTab implements OrderedTabInterface, ConditionalTabInterface
{
    public function __construct(
        Environment $twig,
        TranslatorInterface $translator,
        EventDispatcherInterface $eventDispatcher,
        private readonly ContentTypeService $contentTypeService,
        private readonly ContentService $contentService,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
        private readonly ConfigResolverInterface $configResolver,
    ) {
        parent::__construct($twig, $translator, $eventDispatcher);
    }

    public function getIdentifier(): string
    {
        return 'masilia-taxonomy-usage';
    }

    public function getName(): string
    {
        return $this->translator->trans('usage.tab', [], 'masilia_ibexa_taxonomies');
    }

    public function getOrder(): int
    {
        return 440;
    }

    public function evaluate(array $parameters): bool
    {
        $content = $parameters['content'] ?? null;

        return $content instanceof Content && $this->configuration->getTaxonomyOfContentType($this->contentTypeService->loadContentType($content->contentInfo->contentTypeId)->identifier) !== null;
    }

    public function getTemplate(): string
    {
        return '@ibexadesign/tab/entry_usage.html.twig';
    }

    /**
     * @param array<string, mixed> $contextParameters
     *
     * @return array<string, mixed>
     */
    public function getTemplateParameters(array $contextParameters = []): array
    {
        $content = $contextParameters['content'];
        \assert($content instanceof Content);

        try {
            $ids = $this->assignments->loadContentIds($this->taxonomies->loadEntry($content->id));
        } catch (TaxonomyEntryNotFound|UnauthorizedException) {
            $ids = [];
        }

        $items = [];
        foreach (\array_slice($ids, 0, (int) $this->configResolver->getParameter('masilia_taxonomy.admin_ui.contents_limit')) as $contentId) {
            try {
                $info = $this->contentService->loadContentInfo($contentId);
            } catch (NotFoundException|UnauthorizedException) {
                continue;
            }
            if ($info->mainLocationId !== null) {
                $items[] = ['name' => $info->name, 'contentId' => $info->id, 'locationId' => $info->mainLocationId];
            }
        }

        return array_replace($contextParameters, ['usage_total' => \count($ids), 'usage_items' => $items]);
    }
}
