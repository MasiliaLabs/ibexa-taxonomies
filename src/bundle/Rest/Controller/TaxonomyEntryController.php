<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Rest\Controller;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Rest\Message;
use Ibexa\Rest\Server\Controller as RestController;
use Ibexa\Rest\Server\Values\NoContent;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Rest\Values\CreatedTaxonomyEntry;
use Masilia\IbexaTaxonomies\Rest\Values\TaxonomyEntryList;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The taxonomies in the REST API of Ibexa: read the entries of a taxonomy (masilia_taxonomy/read), create, move and delete them
 * (masilia_taxonomy/manage). Bodies and answers use the media types application/vnd.masilia.api.TaxonomyEntry*.
 *
 * @internal
 */
final class TaxonomyEntryController extends RestController
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly PermissionResolver $permissions,
    ) {
    }

    #[Route('/taxonomy/{taxonomy}/entries', name: 'masilia.rest.taxonomies.list', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['GET'])]
    public function list(string $taxonomy): TaxonomyEntryList
    {
        $this->require('read');

        try {
            return new TaxonomyEntryList($taxonomy, $this->taxonomies->loadAllEntries($taxonomy));
        } catch (TaxonomyNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        }
    }

    #[Route('/taxonomy/entries/{id}', name: 'masilia.rest.taxonomies.entry', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function load(int $id): TaxonomyEntry
    {
        $this->require('read');

        return $this->entry($id);
    }

    #[Route('/taxonomy/{taxonomy}/entries/identifier/{identifier}', name: 'masilia.rest.taxonomies.by_identifier', requirements: ['taxonomy' => '[a-z0-9_\-]+', 'identifier' => '[A-Za-z0-9_\-]+'], methods: ['GET'])]
    public function loadByIdentifier(string $taxonomy, string $identifier): TaxonomyEntry
    {
        $this->require('read');

        try {
            return $this->taxonomies->loadEntryByIdentifier($taxonomy, $identifier);
        } catch (TaxonomyEntryNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        }
    }

    #[Route('/taxonomy/{taxonomy}/entries', name: 'masilia.rest.taxonomies.create', requirements: ['taxonomy' => '[a-z0-9_\-]+'], methods: ['POST'])]
    public function create(Request $request, string $taxonomy): CreatedTaxonomyEntry
    {
        $this->require('manage');
        $struct = $this->inputDispatcher->parse(new Message(['Content-Type' => $request->headers->get('Content-Type'), 'Url' => $request->getPathInfo()], $request->getContent()));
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
        $input = $this->inputDispatcher->parse(new Message(['Content-Type' => $request->headers->get('Content-Type'), 'Url' => $request->getPathInfo()], $request->getContent()));
        $parentId = is_array($input) ? ($input['parentId'] ?? null) : null;

        try {
            return $this->taxonomies->moveEntry($this->entry($id), $parentId === null ? null : $this->entry((int) $parentId));
        } catch (InvalidTaxonomyEntry $e) {
            throw new InvalidArgumentException('parentId', $e->getMessage());
        }
    }

    #[Route('/taxonomy/entries/{id}', name: 'masilia.rest.taxonomies.delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): NoContent
    {
        $this->require('manage');
        $this->taxonomies->deleteEntry($this->entry($id));

        return new NoContent();
    }

    private function entry(int $id): TaxonomyEntry
    {
        try {
            return $this->taxonomies->loadEntry($id);
        } catch (TaxonomyEntryNotFound $e) {
            throw new NotFoundException('taxonomy entry', $e->getMessage());
        }
    }

    private function require(string $function): void
    {
        if ($this->permissions->hasAccess('masilia_taxonomy', $function) === false) {
            throw new UnauthorizedException('masilia_taxonomy', $function);
        }
    }
}
