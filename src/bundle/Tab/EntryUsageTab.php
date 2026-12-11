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
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The Content tab of the location view of an entry: the contents that use it (the current version of each), a page at a time, with the
 * buttons to give the entry to other contents (Universal Discovery Widget) and to take it off the ones checked. Off for a taxonomy with
 * `assigned_content_tab: false`.
 *
 * @internal
 */
final class EntryUsageTab extends AbstractEventDispatchingTab implements OrderedTabInterface, ConditionalTabInterface
{
    /** The query parameter that carries the page of the list. */
    private const string PAGE_PARAMETER = 'masilia_page';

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
        private readonly RequestStack $requests,
        private readonly AuthorizationCheckerInterface $authorization,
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

        if (!$content instanceof Content) {
            return false;
        }
        $taxonomy = $this->configuration->getTaxonomyOfContentType($this->contentTypeService->loadContentType($content->contentInfo->contentTypeId)->identifier);

        return $taxonomy !== null && $this->configuration->hasAssignedContentTab($taxonomy);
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

        $perPage = max(1, (int) $this->configResolver->getParameter('masilia_taxonomy.admin_ui.contents_limit'));
        $pages = max(1, (int) ceil(\count($ids) / $perPage));
        $page = min($pages, max(1, (int) $this->requests->getCurrentRequest()?->query->get(self::PAGE_PARAMETER, 1)));

        $items = [];
        foreach (\array_slice($ids, ($page - 1) * $perPage, $perPage) as $contentId) {
            try {
                $info = $this->contentService->loadContentInfo($contentId);
                $type = $this->contentTypeService->loadContentType($info->contentTypeId);
            } catch (NotFoundException|UnauthorizedException) {
                continue;
            }
            if ($info->mainLocationId !== null) {
                $items[] = [
                    'name' => $info->name,
                    'contentId' => $info->id,
                    'locationId' => $info->mainLocationId,
                    'type' => $type->getName() ?? $type->identifier,
                    'modified' => $info->modificationDate,
                    'language' => $info->mainLanguageCode,
                ];
            }
        }

        return array_replace($contextParameters, [
            'usage_total' => \count($ids),
            'usage_items' => $items,
            'usage_page' => $page,
            'usage_pages' => $pages,
            'usage_page_parameter' => self::PAGE_PARAMETER,
            'usage_entry_id' => $content->id,
            'usage_can_assign' => $this->authorization->isGranted(new Attribute('masilia_taxonomy', 'assign')),
        ]);
    }
}
