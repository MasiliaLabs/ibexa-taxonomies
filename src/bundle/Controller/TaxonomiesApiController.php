<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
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

    private const int CONTENTS_LIMIT = 100;

    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly LanguageService $languageService,
        private readonly ContentService $contentService,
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
            'canManage' => $this->isGranted(new Attribute('masilia_taxonomy', 'manage')),
            'mainLanguage' => $this->languageService->getDefaultLanguageCode(),
            'languages' => $languages,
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
            ));
        } catch (InvalidTaxonomyEntry|TaxonomyEntryNotFound $e) {
            return $this->invalid($e);
        }

        return new JsonResponse($this->dto($entry, 0), Response::HTTP_CREATED);
    }

    #[Route('/entries/{id}', name: self::ROUTE_PREFIX.'update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(Request $request, int $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'manage'));
        $body = $this->body($request);

        try {
            $entry = $this->taxonomies->updateEntry($this->taxonomies->loadEntry($id), new TaxonomyEntryUpdateStruct(
                is_string($body['identifier'] ?? null) ? $body['identifier'] : null,
                isset($body['names']) ? $this->names($body['names']) : null,
                array_key_exists('icon', $body) ? (string) $this->nullableString($body['icon']) : null,
                array_key_exists('color', $body) ? (string) $this->nullableString($body['color']) : null,
            ));
        } catch (TaxonomyEntryNotFound $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (InvalidTaxonomyEntry $e) {
            return $this->invalid($e);
        }

        return new JsonResponse($this->dto($entry, $this->assignments->usageCounts([$entry->id])[$entry->id] ?? 0));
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
            $deleted = $this->taxonomies->deleteEntry($this->taxonomies->loadEntry($id));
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
        foreach (array_slice($ids, 0, self::CONTENTS_LIMIT) as $contentId) {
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

    /** @return array<string, mixed> */
    private function dto(TaxonomyEntry $entry, int $usages): array
    {
        return [
            'id' => $entry->id,
            'identifier' => $entry->identifier,
            'names' => $entry->names,
            'mainLanguage' => $entry->mainLanguageCode,
            'parentId' => $entry->parentId,
            'level' => $entry->level,
            'icon' => $entry->icon,
            'color' => $entry->color,
            'usages' => $usages,
        ];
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
