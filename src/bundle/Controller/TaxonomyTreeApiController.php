<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaSites\SiteReader;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Masilia\IbexaTaxonomies\Suggestion\EntrySuggester;
use Masilia\IbexaTaxonomies\Suggestion\SuggestionUnavailable;
use Masilia\IbexaTaxonomies\Tree\TreeApi;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the taxonomy tree of the admin (left of the folder and entry views, and the picker of a taxonomy field) asks for, as JSON. Reads
 * need masilia_taxonomy/read for the taxonomy, writes masilia_taxonomy/manage; the writes carry the CSRF token of the page in the
 * X-CSRF-Token header (see CsrfTokenSubscriber). Hidden entries are listed (greyed) for who may manage the taxonomy only.
 *
 * @internal
 */
#[Route('/api/masilia/taxonomies/tree')]
final class TaxonomyTreeApiController extends Controller
{
    public const string ROUTE_PREFIX = 'masilia.ibexa_taxonomies.tree.';

    public function __construct(
        private readonly TreeApi $tree,
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly TaxonomyAccess $access,
        private readonly ConfigResolverInterface $configResolver,
        private readonly EntrySuggester $suggester,
        private readonly ?SiteReader $sites = null,
    ) {
    }

    /** The taxonomies the user may read, to start a tree: name, label, and whether the user may manage it. */
    #[Route('/taxonomies', name: self::ROUTE_PREFIX.'taxonomies', methods: ['GET'])]
    public function taxonomies(): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'read'));
        $list = [];
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            if ($this->access->canRead($taxonomy)) {
                $list[] = ['name' => $taxonomy, 'label' => $this->configuration->getLabel($taxonomy), 'canManage' => $this->access->canManage($taxonomy)];
            }
        }

        return new JsonResponse(['taxonomies' => $list, 'deleteLimit' => $this->deleteLimit(), 'suggestions' => $this->suggester->isEnabled()]);
    }

    #[Route('/root/{taxonomy}', name: self::ROUTE_PREFIX.'root', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function root(Request $request, string $taxonomy): JsonResponse
    {
        $scope = $this->scope($request, $taxonomy);

        return $this->guard(fn (): array => $this->tree->root($taxonomy, $this->language($request), $this->access->canManage($taxonomy, $scope), $scope) + ['canManage' => $this->access->canManage($taxonomy, $scope), 'deleteLimit' => $this->deleteLimit(), 'sites' => $this->sitesOf($taxonomy)]);
    }

    /**
     * The sites of a taxonomy that the user may read, to choose from in the tree: what a user sees comes from the policies, not from the
     * admin siteaccess. Empty for a taxonomy without sites.
     *
     * @return list<array{scope: string, label: string}>
     */
    private function sitesOf(string $taxonomy): array
    {
        $sites = [];
        foreach ($this->configuration->getScopes($taxonomy) as $scope) {
            if ($this->access->canRead($taxonomy, $scope)) {
                $sites[] = ['scope' => $scope, 'label' => $this->sites?->find($scope)->name ?? $scope];
            }
        }

        return $sites;
    }

    #[Route('/children/{id}', name: self::ROUTE_PREFIX.'children', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function children(Request $request, int $id): JsonResponse
    {
        return $this->guard(function () use ($request, $id): array {
            $entry = $this->entry($id, 'read');
            $limit = $request->query->get('limit');

            return $this->tree->children(
                $entry,
                $this->language($request),
                $this->access->canManage($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE),
                $request->query->getInt('offset'),
                \is_string($limit) && ctype_digit($limit) && (int) $limit > 0 ? (int) $limit : null,
            );
        });
    }

    /** The levels that open the way to the entries ?ids[]=..: the current entry of the view, the chosen ones of a field. */
    #[Route('/subtree/{taxonomy}', name: self::ROUTE_PREFIX.'subtree', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function subtree(Request $request, string $taxonomy): JsonResponse
    {
        $scope = $this->scope($request, $taxonomy);

        return $this->guard(fn (): array => ['levels' => $this->tree->subtree($taxonomy, $this->readableIds($this->ids($request->query->all('ids')), $taxonomy, $scope), $this->language($request), $this->access->canManage($taxonomy, $scope), $scope)]);
    }

    #[Route('/search/{taxonomy}', name: self::ROUTE_PREFIX.'search', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function search(Request $request, string $taxonomy): JsonResponse
    {
        $scope = $this->scope($request, $taxonomy);

        return $this->guard(fn (): array => ['results' => $this->tree->search($taxonomy, $request->query->getString('query'), $this->language($request), $this->access->canManage($taxonomy, $scope), $scope)]);
    }

    /**
     * The entries nearest in meaning to a text (what the editor wrote in the content being edited). Body: {"text": "...", "exclude": [ids
     * already chosen or turned down], "rootEntryId": the branch limit of the field, "limit": int, "scope": the site}. Needs masilia_taxonomy/assign; answers
     * 503 when the suggestions are not set up (no embedding model, no vectors in the index).
     */
    #[Route('/{taxonomy}/suggest', name: self::ROUTE_PREFIX.'suggest', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function suggest(Request $request, string $taxonomy): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', 'assign'));
        if (!$this->configuration->hasTaxonomy($taxonomy) || !$this->access->canRead($taxonomy)) {
            throw $this->createAccessDeniedException();
        }
        $body = $this->body($request);
        $text = \is_string($body['text'] ?? null) ? $body['text'] : '';
        if (trim($text) === '') {
            return $this->invalid('text must not be empty.');
        }

        try {
            $entries = $this->suggester->suggest(
                $taxonomy,
                $text,
                $this->ids($body['exclude'] ?? null),
                \is_int($body['rootEntryId'] ?? null) ? $body['rootEntryId'] : 0,
                \is_int($body['limit'] ?? null) ? $body['limit'] : null,
                $this->checkedScope(\is_string($body['scope'] ?? null) ? $body['scope'] : '', $taxonomy),
            );
        } catch (SuggestionUnavailable $e) {
            return new JsonResponse(['error' => ['code' => 'suggestions_unavailable', 'message' => $e->getMessage()]], Response::HTTP_SERVICE_UNAVAILABLE);
        } catch (TaxonomyNotFound $e) {
            return new JsonResponse(['error' => ['code' => 'not_found', 'message' => $e->getMessage()]], Response::HTTP_NOT_FOUND);
        }

        return $this->guard(fn (): array => ['suggestions' => $this->tree->describe($entries, $this->language($request), false)]);
    }

    /**
     * Body: {"ids": [..], "parentId": int|null} to move under an entry (null: to the top), or {"ids": [..], "siblingId": int,
     * "position": "prev"|"next"} to put them before or after a sibling (which also moves them to its parent).
     */
    #[Route('/{taxonomy}/move', name: self::ROUTE_PREFIX.'move', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function move(Request $request, string $taxonomy): JsonResponse
    {
        $this->allow('manage', $taxonomy);
        $body = $this->body($request);
        $ids = $this->ids($body['ids'] ?? null);
        if ($ids === []) {
            return $this->invalid('ids must hold at least one entry id.');
        }
        $position = \is_string($body['position'] ?? null) ? $body['position'] : null;
        if (isset($body['siblingId']) && !\in_array($position, [TaxonomyServiceInterface::MOVE_POSITION_PREV, TaxonomyServiceInterface::MOVE_POSITION_NEXT], true)) {
            return $this->invalid('position must be "prev" or "next".');
        }

        return $this->guard(fn (): array => $this->tree->move(
            $this->ofTaxonomy($ids, $taxonomy),
            \is_int($body['parentId'] ?? null) ? $body['parentId'] : null,
            \is_int($body['siblingId'] ?? null) ? $body['siblingId'] : null,
            $position,
        ));
    }

    /** Body: {"ids": [..]}: each entry goes with its subtree, unless that subtree reaches the delete limit. */
    #[Route('/{taxonomy}/delete', name: self::ROUTE_PREFIX.'delete', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function delete(Request $request, string $taxonomy): JsonResponse
    {
        $this->allow('manage', $taxonomy);
        $ids = $this->ids($this->body($request)['ids'] ?? null);
        if ($ids === []) {
            return $this->invalid('ids must hold at least one entry id.');
        }

        return $this->guard(fn (): array => $this->tree->delete($this->ofTaxonomy($ids, $taxonomy), $this->deleteLimit()));
    }

    /** The site asked for with `?scope=` (the shared admin shows every site it may read, or one), read-checked for this user; null when none is asked. */
    private function scope(Request $request, string $taxonomy): ?string
    {
        $this->allow('read', $taxonomy);

        return $this->checkedScope($request->query->getString('scope'), $taxonomy);
    }

    /**
     * Leaves out the entries that are not of this taxonomy, or of a site that the user may not read (the levels of the tree open to each).
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function readableIds(array $ids, string $taxonomy, ?string $scope = null): array
    {
        $readable = [];
        foreach ($this->taxonomies->loadEntries($ids) as $entry) {
            if ($entry->taxonomy === $taxonomy && ($scope === null || $entry->scope === $scope) && $this->access->canRead($taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE)) {
                $readable[] = $entry->id;
            }
        }

        return $readable;
    }

    /** @return string|null the site if one is given and is one of the taxonomy that the user may read */
    private function checkedScope(string $scope, string $taxonomy): ?string
    {
        if ($scope === '') {
            return null;
        }
        if (!\in_array($scope, $this->configuration->getScopes($taxonomy), true) || !$this->access->canRead($taxonomy, $scope)) {
            throw $this->createAccessDeniedException();
        }

        return $scope;
    }

    private function allow(string $function, string $taxonomy): void
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', $function));
        if (!$this->configuration->hasTaxonomy($taxonomy) || !($function === 'read' ? $this->access->canRead($taxonomy) : $this->access->canManage($taxonomy))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function entry(int $id, string $function): TaxonomyEntry
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_taxonomy', $function));
        $entry = $this->taxonomies->loadEntry($id);
        if (!($function === 'read' ? $this->access->canRead($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE) : $this->access->canManage($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE))) {
            throw $this->createAccessDeniedException();
        }

        return $entry;
    }

    /**
     * Keeps the ids of the entries of this taxonomy (a bulk request never touches another one).
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function ofTaxonomy(array $ids, string $taxonomy): array
    {
        return array_values(array_map(
            static fn (TaxonomyEntry $entry): int => $entry->id,
            array_filter($this->taxonomies->loadEntries($ids), static fn (TaxonomyEntry $entry): bool => $entry->taxonomy === $taxonomy),
        ));
    }

    /** @param callable(): array<string, mixed> $work */
    private function guard(callable $work): JsonResponse
    {
        try {
            return new JsonResponse($work());
        } catch (TaxonomyEntryNotFound|TaxonomyNotFound $e) {
            return new JsonResponse(['error' => ['code' => 'not_found', 'message' => $e->getMessage()]], Response::HTTP_NOT_FOUND);
        } catch (UnauthorizedException $e) {
            return new JsonResponse(['error' => ['code' => 'forbidden', 'message' => $e->getMessage()]], Response::HTTP_FORBIDDEN);
        }
    }

    private function invalid(string $message): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => 'invalid_request', 'message' => $message]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function language(Request $request): ?string
    {
        $language = $request->query->get('language');

        return \is_string($language) && preg_match('/^[a-zA-Z]{2,3}-[A-Za-z]{2}$/', $language) === 1 ? $language : null;
    }

    /** @return list<int> */
    private function ids(mixed $values): array
    {
        $ids = [];
        foreach (\is_array($values) ? $values : [] as $value) {
            if (\is_int($value) || (\is_string($value) && ctype_digit($value))) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return \is_array($body) ? $body : [];
    }

    private function deleteLimit(): int
    {
        return (int) $this->configResolver->getParameter('masilia_taxonomy.admin_ui.delete_subtree_size_limit');
    }
}
