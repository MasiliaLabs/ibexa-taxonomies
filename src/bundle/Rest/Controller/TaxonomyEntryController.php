<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Rest\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\BadStateException;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Rest\Message;
use Ibexa\Rest\Server\Controller as RestController;
use Ibexa\Rest\Server\Values\NoContent;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
use Masilia\IbexaTaxonomies\Rest\Values\CreatedTaxonomyEntry;
use Masilia\IbexaTaxonomies\Rest\Values\TaxonomyEntryBulkResult;
use Masilia\IbexaTaxonomies\Rest\Values\TaxonomyEntryList;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Masilia\IbexaTaxonomies\Service\BulkAssigner;
use Masilia\IbexaTaxonomies\Tree\TreeApi;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The taxonomies in the REST API of Ibexa: read the entries of a taxonomy (masilia_taxonomy/read), create, change, move and delete them,
 * one or several at once (masilia_taxonomy/manage), and give them to contents or take them off (masilia_taxonomy/assign). Bodies and answers use the media types application/vnd.masilia.api.TaxonomyEntry*.
 *
 * @internal
 */
final class TaxonomyEntryController extends RestController
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly PermissionResolver $permissions,
        private readonly TaxonomyAccess $access,
        private readonly ConfigResolverInterface $configResolver,
        private readonly TreeApi $tree,
        private readonly BulkAssigner $bulkAssigner,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
        private readonly ContentService $contentService,
    ) {
    }

    #[Route('/taxonomy/{taxonomy}/entries', name: 'masilia.rest.taxonomies.list', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function list(Request $request, string $taxonomy): TaxonomyEntryList
    {
        $this->require('read', $taxonomy);
        [$offset, $limit] = $this->page($request);

        try {
            return new TaxonomyEntryList(
                $this->taxonomies->loadAllEntries($taxonomy, $offset, $limit),
                'masilia.rest.taxonomies.list',
                ['taxonomy' => $taxonomy],
                $this->taxonomies->countAllEntries($taxonomy),
            );
        } catch (TaxonomyNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        }
    }

    /** The children of an entry (a page of them with ?offset and ?limit), in their order. */
    #[Route('/taxonomy/entries/{id}/children', name: 'masilia.rest.taxonomies.children', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function children(Request $request, int $id): TaxonomyEntryList
    {
        $this->require('read');
        $entry = $this->entry($id);
        $this->require('read', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        [$offset, $limit] = $this->page($request);

        return new TaxonomyEntryList(
            $this->taxonomies->loadChildren($entry, false, $offset, $limit),
            'masilia.rest.taxonomies.children',
            ['id' => $id],
            $this->taxonomies->countChildren($entry),
        );
    }

    /** The entry of a content (the id of an entry is the id of its content: this is the same as loading it by id, that also tells the content does not belong to a taxonomy). */
    #[Route('/taxonomy/entries/content-id/{contentId}', name: 'masilia.rest.taxonomies.by_content_id', requirements: ['contentId' => '\d+'], methods: ['GET'])]
    public function loadByContentId(int $contentId): TaxonomyEntry
    {
        $this->require('read');

        try {
            $entry = $this->taxonomies->loadEntryByContentId($contentId);
        } catch (TaxonomyEntryNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        }
        $this->require('read', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);

        return $entry;
    }

    /** What is given in the body is changed (identifier, names, descriptions, image); the rest is left as it is. */
    #[Route('/taxonomy/entries/{id}', name: 'masilia.rest.taxonomies.update', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function update(Request $request, int $id): TaxonomyEntry
    {
        $this->require('manage');
        $entry = $this->entry($id);
        $this->require('manage', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $struct = $this->input($request);
        if (!$struct instanceof TaxonomyEntryUpdateStruct) {
            throw new InvalidArgumentException('body', 'The body must be a TaxonomyEntryUpdate.');
        }

        try {
            return $this->taxonomies->updateEntry($entry, $struct);
        } catch (InvalidTaxonomyEntry $e) {
            throw new InvalidArgumentException('entry', $e->getMessage());
        }
    }

    /** Deletes the entries of ?ids=1,2,3 with what is below them, each one on its own: the ones that could not be are listed with the reason. */
    #[Route('/taxonomy/{taxonomy}/entries', name: 'masilia.rest.taxonomies.bulk_delete', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['DELETE'])]
    public function bulkDelete(Request $request, string $taxonomy): TaxonomyEntryBulkResult
    {
        $this->require('manage', $taxonomy);
        $ids = $this->idsOf($request);
        if ($ids === []) {
            throw new InvalidArgumentException('ids', 'Give the entries to delete in ?ids=1,2,3.');
        }
        [$inside, $skipped] = $this->inTaxonomy($taxonomy, $ids);
        $result = $this->tree->delete($inside, (int) $this->configResolver->getParameter('masilia_taxonomy.admin_ui.delete_subtree_size_limit'));

        return new TaxonomyEntryBulkResult($result['done'], $skipped + $result['skipped']);
    }

    /** Moves several entries, under an entry (or to the top level) or next to one, one by one in the order given. */
    #[Route('/taxonomy/{taxonomy}/entries/move', name: 'masilia.rest.taxonomies.bulk_move', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function bulkMove(Request $request, string $taxonomy): TaxonomyEntryBulkResult
    {
        $this->require('manage', $taxonomy);
        $input = $this->input($request);
        if (!\is_array($input) || !isset($input['ids'])) {
            throw new InvalidArgumentException('body', 'The body must be a TaxonomyEntryBulkMove.');
        }
        [$inside, $skipped] = $this->inTaxonomy($taxonomy, $input['ids']);
        $result = $this->tree->move($inside, $input['parentId'], $input['siblingId'], $input['position']);

        return new TaxonomyEntryBulkResult($result['done'], $skipped + $result['skipped']);
    }

    /** Gives the entry to the contents of the body, through the field of each that belongs to its taxonomy (a new published version of each). */
    #[Route('/taxonomy/entries/{id}/assign-to-content', name: 'masilia.rest.taxonomies.assign_to_content', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function assignToContent(Request $request, int $id): TaxonomyEntryBulkResult
    {
        return $this->assign($request, $id, true);
    }

    /** Takes the entry off the contents of the body. */
    #[Route('/taxonomy/entries/{id}/unassign-from-content', name: 'masilia.rest.taxonomies.unassign_from_content', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function unassignFromContent(Request $request, int $id): TaxonomyEntryBulkResult
    {
        return $this->assign($request, $id, false);
    }

    /** The entries a content has (its published version), of the taxonomies the user may read. */
    #[Route('/taxonomy/assignments/content/{contentId}', name: 'masilia.rest.taxonomies.content_assignments', requirements: ['contentId' => '\d+'], methods: ['GET'])]
    public function contentAssignments(int $contentId): TaxonomyEntryList
    {
        $this->require('read');
        $info = $this->contentService->loadContentInfo($contentId);
        $ids = array_values(array_unique(array_map(static fn ($assignment): int => $assignment->entryId, $this->assignments->loadAssignments($contentId, $info->currentVersionNo))));
        $entries = array_values(array_filter($this->taxonomies->loadEntries($ids), fn (TaxonomyEntry $entry): bool => $this->access->canRead($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE)));

        return new TaxonomyEntryList($entries, 'masilia.rest.taxonomies.content_assignments', ['contentId' => $contentId], \count($entries));
    }

    #[Route('/taxonomy/entries/{id}', name: 'masilia.rest.taxonomies.entry', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function load(int $id): TaxonomyEntry
    {
        $this->require('read');
        $entry = $this->entry($id);
        $this->require('read', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);

        return $entry;
    }

    #[Route('/taxonomy/{taxonomy}/entries/identifier/{identifier}', name: 'masilia.rest.taxonomies.by_identifier', requirements: ['taxonomy' => '[a-z0-9_\-]+', 'identifier' => '[A-Za-z0-9_\-]+'], methods: ['GET'])]
    public function loadByIdentifier(string $taxonomy, string $identifier, ?Request $request = null): TaxonomyEntry
    {
        $this->require('read', $taxonomy);
        // The same identifier may exist in several sites: `?scope=` says which one (without it, the first found).
        $scope = $request?->query->getString('scope');

        try {
            $entry = $this->taxonomies->loadEntryByIdentifier($taxonomy, $identifier, $scope === null || $scope === '' ? null : $scope);
        } catch (TaxonomyEntryNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        }
        $this->require('read', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);

        return $entry;
    }

    #[Route('/taxonomy/{taxonomy}/entries', name: 'masilia.rest.taxonomies.create', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function create(Request $request, string $taxonomy): CreatedTaxonomyEntry
    {
        $this->require('manage', $taxonomy);
        $struct = $this->input($request);
        if (!$struct instanceof TaxonomyEntryCreateStruct) {
            throw new InvalidArgumentException('body', 'The body must be a TaxonomyEntryCreate.');
        }
        $struct->taxonomy = $taxonomy;

        try {
            return new CreatedTaxonomyEntry($this->taxonomies->createEntry($struct));
        } catch (TaxonomyNotFound|TaxonomyEntryNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        } catch (InvalidTaxonomyEntry $e) {
            throw new InvalidArgumentException('entry', $e->getMessage());
        }
    }

    #[Route('/taxonomy/entries/{id}/move', name: 'masilia.rest.taxonomies.move', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function move(Request $request, int $id): TaxonomyEntry
    {
        $this->require('manage');
        $entry = $this->entry($id);
        $this->require('manage', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $input = $this->input($request);
        $parentId = is_array($input) ? ($input['parentId'] ?? null) : null;

        try {
            return $this->taxonomies->moveEntry($entry, $parentId === null ? null : $this->entry((int) $parentId));
        } catch (InvalidTaxonomyEntry $e) {
            throw new InvalidArgumentException('parentId', $e->getMessage());
        }
    }

    #[Route('/taxonomy/entries/{id}', name: 'masilia.rest.taxonomies.delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): NoContent
    {
        $this->require('manage');
        $entry = $this->entry($id);
        $this->require('manage', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $limit = (int) $this->configResolver->getParameter('masilia_taxonomy.admin_ui.delete_subtree_size_limit');
        $size = 1 + \count($this->taxonomies->loadDescendants($entry, true));
        if ($limit > 0 && $size >= $limit) {
            throw new BadStateException('entry', sprintf('The entry has %d entries in its subtree: an entry with %d or more is not deleted at once (delete_subtree_size_limit).', $size, $limit));
        }
        $this->taxonomies->deleteEntry($entry);

        return new NoContent();
    }

    private function assign(Request $request, int $id, bool $add): TaxonomyEntryBulkResult
    {
        $this->require('assign');
        $entry = $this->entry($id);
        $this->require('read', $entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $contentIds = $this->input($request);
        if (!\is_array($contentIds) || $contentIds === []) {
            throw new InvalidArgumentException('body', 'The body must be a TaxonomyEntryContents.');
        }
        $result = $this->bulkAssigner->applyAuto($entry, array_values($contentIds), $add);

        return new TaxonomyEntryBulkResult($result['done'], $result['skipped']);
    }

    /**
     * @param array<mixed> $ids
     *
     * @return array{0: list<int>, 1: array<int, string>} the entries that are in the taxonomy, and the reason for each one that is not
     */
    private function inTaxonomy(string $taxonomy, array $ids): array
    {
        $entries = $this->taxonomies->loadEntries(array_values(array_map(intval(...), $ids)));
        $inside = [];
        $skipped = [];
        foreach (array_unique(array_map(intval(...), $ids)) as $id) {
            if (!isset($entries[$id])) {
                $skipped[$id] = sprintf('There is no taxonomy entry %d.', $id);
            } elseif ($entries[$id]->taxonomy !== $taxonomy) {
                $skipped[$id] = sprintf('The entry %d belongs to the taxonomy "%s", not "%s".', $id, $entries[$id]->taxonomy, $taxonomy);
            } else {
                $inside[] = $id;
            }
        }

        return [$inside, $skipped];
    }

    /**
     * The entry ids of ?ids=1,2,3 (or ?ids[]=1&ids[]=2).
     *
     * @return list<int>
     */
    private function idsOf(Request $request): array
    {
        $raw = $request->query->all()['ids'] ?? '';
        $list = \is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_unique(array_filter(array_map(intval(...), $list), static fn (int $id): bool => $id > 0)));
    }

    /** What the body parser of the media type makes of the request. */
    private function input(Request $request): mixed
    {
        return $this->inputDispatcher->parse(new Message(['Content-Type' => $request->headers->get('Content-Type'), 'Url' => $request->getPathInfo()], $request->getContent()));
    }

    /** @return array{0: int, 1: int|null} the offset and the limit of ?offset and ?limit (no limit when it is not given) */
    private function page(Request $request): array
    {
        $limit = $request->query->has('limit') ? max(1, $request->query->getInt('limit')) : null;

        return [max(0, $request->query->getInt('offset')), $limit];
    }

    private function entry(int $id): TaxonomyEntry
    {
        try {
            return $this->taxonomies->loadEntry($id);
        } catch (TaxonomyEntryNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        }
    }

    /** The policy must be granted to the user at all and, once the taxonomy is known, for that taxonomy (the Taxonomy limitation). */
    private function require(string $function, ?string $taxonomy = null, ?string $scope = null): void
    {
        $allowed = $this->permissions->hasAccess('masilia_taxonomy', $function) !== false;
        if ($allowed && $taxonomy !== null) {
            $allowed = $function === 'manage' ? $this->access->canManage($taxonomy, $scope) : $this->access->canRead($taxonomy, $scope);
        }
        if (!$allowed) {
            throw new UnauthorizedException('masilia_taxonomy', $function);
        }
    }
}
