<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the script of the content edit form asks for, as JSON: "Add an entry" under a taxonomy field creates an entry (the rest of the
 * taxonomy is managed in the content tree of Ibexa). Changed with masilia_taxonomy/manage; the request carries the CSRF token of the
 * page in the X-CSRF-Token header (see CsrfTokenSubscriber).
 *
 * @internal
 */
#[Route('/api/masilia/taxonomies')]
final class TaxonomiesApiController extends Controller
{
    public const string ROUTE_PREFIX = 'masilia.ibexa_taxonomies.api.';

    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly LanguageService $languageService,
    ) {
    }

    #[Route('/taxonomy/{taxonomy}/entries', name: self::ROUTE_PREFIX.'create', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function create(Request $request, string $taxonomy): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'manage'));
        $body = $this->body($request);
        $main = \is_string($body['mainLanguage'] ?? null) && $body['mainLanguage'] !== '' ? $body['mainLanguage'] : $this->languageService->getDefaultLanguageCode();

        try {
            $entry = $this->taxonomies->createEntry(new TaxonomyEntryCreateStruct(
                $taxonomy,
                \is_string($body['identifier'] ?? null) ? $body['identifier'] : '',
                $this->names($body['names'] ?? null),
                $main,
                \is_int($body['parentId'] ?? null) ? $body['parentId'] : null,
            ));
        } catch (InvalidTaxonomyEntry|TaxonomyEntryNotFound $e) {
            return $this->invalid($e);
        }

        return new JsonResponse([
            'id' => $entry->id,
            'identifier' => $entry->identifier,
            'names' => $entry->names,
            'mainLanguage' => $entry->mainLanguageCode,
            'parentId' => $entry->parentId,
            'level' => $entry->level,
        ], Response::HTTP_CREATED);
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return \is_array($body) ? $body : [];
    }

    /** @return array<string, string> */
    private function names(mixed $names): array
    {
        $clean = [];
        if (\is_array($names)) {
            foreach ($names as $language => $name) {
                if (\is_string($language) && \is_string($name)) {
                    $clean[$language] = $name;
                }
            }
        }

        return $clean;
    }

    private function invalid(\Throwable $e): JsonResponse
    {
        $path = match (true) {
            str_contains($e->getMessage(), 'identifier') => 'identifier',
            str_contains($e->getMessage(), 'parent') => 'parentId',
            default => 'names',
        };

        return new JsonResponse(
            ['error' => ['code' => 'invalid_entry', 'message' => $e->getMessage()], 'problems' => [['path' => $path, 'message' => $e->getMessage()]]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
