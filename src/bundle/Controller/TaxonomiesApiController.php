<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the scripts of the taxonomy page ask for, as JSON: the entries of a taxonomy with how many contents use each, the writes (create,
 * edit, move, delete) and the contents that use an entry. Seen with masilia_taxonomy/read, changed with masilia_taxonomy/manage. A write
 * carries the CSRF token of the page in the X-CSRF-Token header (see CsrfTokenSubscriber).
 *
 * @internal
 */
#[Route('/api/masilia/taxonomies')]
final class TaxonomiesApiController extends Controller
{
    public const string ROUTE_PREFIX = 'masilia.ibexa_taxonomies.api.';

    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly LanguageService $languageService,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly ConfigResolverInterface $configResolver,
        private readonly TaxonomyAccess $access,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'read'));
    }

    #[Route('/taxonomy/{taxonomy}', name: self::ROUTE_PREFIX.'data', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function data(string $taxonomy): JsonResponse
    {
        if (!$this->configuration->hasTaxonomy($taxonomy)) {
            return $this->error('not_found', sprintf('The taxonomy "%s" is not configured.', $taxonomy), Response::HTTP_NOT_FOUND);
        }
        if (!$this->access->canRead($taxonomy)) {
            return $this->error('forbidden', sprintf('You may not see the taxonomy "%s".', $taxonomy), Response::HTTP_FORBIDDEN);
        }

        $entries = $this->taxonomies->loadAllEntries($taxonomy);
        $usages = $this->assignments->usageCounts(array_map(static fn (TaxonomyEntry $e): int => $e->id, $entries));

        $languages = [];
        foreach ($this->languageService->loadLanguages() as $language) {
            if ($language->enabled) {
                $languages[] = ['code' => $language->languageCode, 'name' => $language->name];
            }
        }

        return new JsonResponse([
            'taxonomy' => $taxonomy,
            'label' => $this->configuration->getLabel($taxonomy),
            'canManage' => $this->access->canManage($taxonomy),
            'mainLanguage' => $this->languageService->getDefaultLanguageCode(),
            'languages' => $languages,
            'fields' => $this->fieldsOf($taxonomy),
            'newUrl' => $this->generateUrl('masilia.ibexa_taxonomies.entry.new', ['taxonomy' => $taxonomy]),
            'editUrl' => $this->generateUrl('masilia.ibexa_taxonomies.entry.edit', ['id' => 0]),
            'canAssign' => $this->isGranted(new Attribute('masilia_taxonomy', 'assign')),
            'entries' => array_map(fn (TaxonomyEntry $e): array => $this->dto($e, $usages[$e->id] ?? 0), $entries),
        ]);
    }

    #[Route('/taxonomy/{taxonomy}/entries', name: self::ROUTE_PREFIX.'create', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function create(Request $request, string $taxonomy): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'manage'));
        $body = $this->body($request);
        $names = $this->names($body['names'] ?? null);
        $main = is_string($body['mainLanguage'] ?? null) && $body['mainLanguage'] !== '' ? $body['mainLanguage'] : $this->languageService->getDefaultLanguageCode();

        try {
            $entry = $this->taxonomies->createEntry(new TaxonomyEntryCreateStruct(
                $taxonomy,
                is_string($body['identifier'] ?? null) ? $body['identifier'] : '',
                $names,
                $main,
                is_int($body['parentId'] ?? null) ? $body['parentId'] : null,
                $this->nullableString($body['icon'] ?? null),
                $this->nullableString($body['color'] ?? null),
                null,
                $this->names($body['descriptions'] ?? null),
                is_int($body['imageContentId'] ?? null) ? $body['imageContentId'] : null,
            ));
        } catch (InvalidTaxonomyEntry|TaxonomyEntryNotFound $e) {
            return $this->invalid($e);
        }

        return new JsonResponse($this->dto($entry, 0), Response::HTTP_CREATED);
    }

    #[Route('/entries/{id}/move', name: self::ROUTE_PREFIX.'move', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function move(Request $request, int $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'manage'));
        $body = $this->body($request);

        try {
            $parent = is_int($body['parentId'] ?? null) ? $this->taxonomies->loadEntry($body['parentId']) : null;
            $entry = $this->taxonomies->moveEntry($this->taxonomies->loadEntry($id), $parent);
        } catch (TaxonomyEntryNotFound $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (InvalidTaxonomyEntry $e) {
            return $this->invalid($e, 'parentId');
        }

        return new JsonResponse($this->dto($entry, $this->assignments->usageCounts([$entry->id])[$entry->id] ?? 0));
    }

    #[Route('/entries/{id}', name: self::ROUTE_PREFIX.'delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'manage'));

        try {
            $entry = $this->taxonomies->loadEntry($id);
            $limit = (int) $this->configResolver->getParameter('masilia_taxonomy.admin_ui.delete_subtree_size_limit');
            $size = \count($this->taxonomies->loadDescendants($entry)) + 1;
            if ($limit > 0 && $size > $limit) {
                return $this->error('too_large', sprintf('"%s" and what is below it are %d entries; deleting more than %d at once is refused. Delete the branches one by one.', $entry->identifier, $size, $limit), Response::HTTP_CONFLICT);
            }
            $deleted = $this->taxonomies->deleteEntry($entry);
        } catch (TaxonomyEntryNotFound $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['id' => $id, 'deleted' => $deleted]);
    }

    #[Route('/entries/{id}/contents', name: self::ROUTE_PREFIX.'contents', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function contents(int $id): JsonResponse
    {
        try {
            $entry = $this->taxonomies->loadEntry($id);
        } catch (TaxonomyEntryNotFound $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        }

        $ids = $this->assignments->loadContentIds($entry);
        $items = [];
        foreach (array_slice($ids, 0, (int) $this->configResolver->getParameter('masilia_taxonomy.admin_ui.contents_limit')) as $contentId) {
            try {
                $info = $this->contentService->loadContentInfo($contentId);
            } catch (\Throwable) {
                continue;
            }
            $items[] = [
                'id' => $info->id,
                'name' => $info->name,
                'locationId' => $info->mainLocationId,
                'url' => $info->mainLocationId === null ? null : $this->generateUrl('ibexa.content.view', ['contentId' => $info->id, 'locationId' => $info->mainLocationId]),
            ];
        }

        return new JsonResponse(['total' => \count($ids), 'items' => $items]);
    }

    #[Route('/entries/{id}/assign', name: self::ROUTE_PREFIX.'assign', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function assign(Request $request, int $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'assign'));
        $body = $this->body($request);
        $field = is_string($body['field'] ?? null) ? $body['field'] : '';
        $contentIds = array_values(array_filter(is_array($body['contentIds'] ?? null) ? $body['contentIds'] : [], 'is_int'));
        if ($field === '' || $contentIds === []) {
            return $this->error('invalid_request', 'A field and at least one content are needed.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $entry = $this->taxonomies->loadEntry($id);
        } catch (TaxonomyEntryNotFound $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        }

        $result = ($body['mode'] ?? 'add') === 'remove'
            ? $this->assignments->unassignFromContents($entry, $field, $contentIds)
            : $this->assignments->assignToContents($entry, $field, $contentIds);

        return new JsonResponse($result);
    }

    /**
     * The taxonomy fields that take the taxonomy, with the content types that have them: what the "assign contents" dialog offers.
     *
     * @return list<array{identifier: string, types: list<string>}>
     */
    private function fieldsOf(string $taxonomy): array
    {
        $fields = [];
        foreach ($this->contentTypeService->loadContentTypeGroups() as $group) {
            foreach ($this->contentTypeService->loadContentTypes($group) as $type) {
                foreach ($type->getFieldDefinitions() as $definition) {
                    if ($definition->fieldTypeIdentifier === AssignmentType::IDENTIFIER && ($definition->getFieldSettings()['taxonomy'] ?? null) === $taxonomy) {
                        $fields[$definition->identifier][$type->identifier] = $type->identifier;
                    }
                }
            }
        }
        ksort($fields);

        return array_map(static fn (string $identifier, array $types): array => ['identifier' => $identifier, 'types' => array_values($types)], array_keys($fields), $fields);
    }

    /** @return array<string, mixed> */
    private function dto(TaxonomyEntry $entry, int $usages): array
    {
        return [
            'id' => $entry->id,
            'contentId' => $entry->contentId,
            'identifier' => $entry->identifier,
            'names' => $entry->names,
            'mainLanguage' => $entry->mainLanguageCode,
            'parentId' => $entry->parentId,
            'level' => $entry->level,
            'icon' => $entry->icon,
            'color' => $entry->color,
            'descriptions' => $entry->descriptions,
            'imageContentId' => $entry->imageContentId,
            'imageName' => $this->imageName($entry->imageContentId),
            'usages' => $usages,
        ];
    }

    /** The name of the image content, for the dialog; null when there is none or it is gone. */
    private function imageName(?int $contentId): ?string
    {
        if ($contentId === null) {
            return null;
        }
        try {
            return $this->contentService->loadContentInfo($contentId)->name;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    /** @return array<string, string> */
    private function names(mixed $names): array
    {
        $clean = [];
        if (is_array($names)) {
            foreach ($names as $language => $name) {
                if (is_string($language) && is_string($name)) {
                    $clean[$language] = $name;
                }
            }
        }

        return $clean;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function invalid(\Throwable $e, ?string $path = null): JsonResponse
    {
        $path ??= match (true) {
            str_contains($e->getMessage(), 'identifier') => 'identifier',
            str_contains($e->getMessage(), 'parent') => 'parentId',
            default => 'names',
        };

        return $this->error('invalid_entry', $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, [['path' => $path, 'message' => $e->getMessage()]]);
    }

    /** @param list<array{path: string, message: string}> $problems */
    private function error(string $code, string $message, int $status, array $problems = []): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message], 'problems' => $problems], $status);
    }
}
