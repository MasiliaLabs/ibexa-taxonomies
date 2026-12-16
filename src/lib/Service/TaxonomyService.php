<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Service;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterCreateEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterDeleteEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterMoveEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterMoveEntryRelativeToSiblingEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterUpdateEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeCreateEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeDeleteEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeMoveEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeMoveEntryRelativeToSiblingEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeUpdateEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyNotFound;
use Masilia\Contracts\IbexaTaxonomies\ScopeResolverInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Masilia\IbexaTaxonomies\Tree\EntryWriter;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The entries of the taxonomies. An entry is a content item: it is read from the content tree (EntryReader) and changed through its
 * content (EntryWriter). Its id is the id of its content. What this class adds is what a content does not know: the rules of a
 * taxonomy (identifier and names free, the parent in the same taxonomy), who may manage it, the events and the assignments.
 *
 * @internal
 */
final readonly class TaxonomyService implements TaxonomyServiceInterface
{
    public function __construct(
        private EntryReader $entries,
        private EntryWriter $writer,
        private AssignmentGateway $assignments,
        private TaxonomyConfigurationInterface $configuration,
        private EventDispatcherInterface $dispatcher,
        private ?PermissionResolver $permissions = null,
        private ?ScopeResolverInterface $scopes = null,
    ) {
    }

    public function loadEntry(int $id): TaxonomyEntry
    {
        return $this->entries->find($id) ?? throw TaxonomyEntryNotFound::withId($id);
    }

    /** The manage policy, with its Taxonomy limitation, for this taxonomy (a service run without a user, such as a test, is not checked). */
    private function requireManage(string $taxonomy, ?string $scope = null): void
    {
        if ($this->permissions !== null && !$this->permissions->canUser('masilia_taxonomy', 'manage', new TaxonomyTarget($taxonomy, $scope))) {
            throw new UnauthorizedException('masilia_taxonomy', 'manage');
        }
    }

    public function loadEntryByContentId(int $contentId): TaxonomyEntry
    {
        return $this->loadEntry($contentId);
    }

    public function loadEntryByIdentifier(string $taxonomy, string $identifier, ?string $scope = null): TaxonomyEntry
    {
        $scope = $this->readScope($taxonomy, $scope);
        if ($scope === null && $this->limitedBySite($taxonomy)) {
            // In the admin no site is given: an identifier that exists in several sites is the one of the first site the user may read.
            foreach ($this->configuration->getScopes($taxonomy) as $candidate) {
                $found = $this->permissions?->canUser('masilia_taxonomy', 'read', new TaxonomyTarget($taxonomy, $candidate)) === true ? $this->entries->findInScope($taxonomy, $identifier, $candidate) : null;
                if ($found !== null) {
                    return $found;
                }
            }
        }
        $entry = $scope !== null ? $this->entries->findInScope($taxonomy, $identifier, $scope) : $this->entries->findByIdentifier($taxonomy, $identifier);

        return $entry ?? throw TaxonomyEntryNotFound::withIdentifier($taxonomy, $identifier);
    }

    public function loadEntryByRemoteId(string $remoteId): TaxonomyEntry
    {
        return $this->entries->findByRemoteId($remoteId) ?? throw new TaxonomyEntryNotFound(sprintf('No taxonomy entry has the remote id "%s".', $remoteId));
    }

    public function loadEntries(array $ids): array
    {
        return $this->entries->findMany($ids);
    }

    public function loadRoots(string $taxonomy, bool $includeHidden = false, ?string $scope = null): array
    {
        $this->assertTaxonomy($taxonomy);

        $scope = $this->readScope($taxonomy, $scope);

        return $this->onlyReadable($taxonomy, $scope, $this->entries->roots($taxonomy, $includeHidden, $scope));
    }

    public function loadChildren(TaxonomyEntry $entry, bool $includeHidden = false, int $offset = 0, ?int $limit = null): array
    {
        return \array_slice($this->entries->children($entry, $includeHidden), $offset, $limit);
    }

    public function countChildren(TaxonomyEntry $entry, bool $includeHidden = false): int
    {
        return \count($this->entries->children($entry, $includeHidden));
    }

    public function loadDescendants(TaxonomyEntry $entry, bool $includeHidden = false): array
    {
        return $this->entries->descendants($entry, $includeHidden);
    }

    public function loadAllEntries(string $taxonomy, int $offset = 0, ?int $limit = null, bool $includeHidden = false, ?string $scope = null): array
    {
        $this->assertTaxonomy($taxonomy);

        $scope = $this->readScope($taxonomy, $scope);

        return array_slice($this->onlyReadable($taxonomy, $scope, $this->entries->all($taxonomy, $includeHidden, $scope)), $offset, $limit);
    }

    public function countAllEntries(string $taxonomy, bool $includeHidden = false, ?string $scope = null): int
    {
        $this->assertTaxonomy($taxonomy);

        $scope = $this->readScope($taxonomy, $scope);
        if ($scope !== null || !$this->limitedBySite($taxonomy)) {
            return $this->entries->count($taxonomy, $includeHidden, $scope);
        }

        return \count($this->onlyReadable($taxonomy, $scope, $this->entries->all($taxonomy, $includeHidden)));
    }

    public function getPath(TaxonomyEntry $entry): array
    {
        $ancestors = $this->entries->findMany($entry->path);

        return [...array_map(static fn (int $id): TaxonomyEntry => $ancestors[$id], array_values(array_filter($entry->path, static fn (int $id): bool => isset($ancestors[$id])))), $entry];
    }

    public function createEntry(TaxonomyEntryCreateStruct $struct): TaxonomyEntry
    {
        $this->assertTaxonomy($struct->taxonomy);
        // The scope (the site of the entry) is known before the check: the role may be limited to some sites.
        $scope = $this->writeScope($struct->taxonomy, $struct->parentId, $struct->scope);
        $this->requireManage($struct->taxonomy, $scope);
        $identifier = $this->checkIdentifier($struct->identifier);
        $names = $this->checkNames($struct->names, $struct->mainLanguageCode);
        $this->assertParent($struct->taxonomy, $struct->parentId, null);
        $this->assertIdentifierFree($struct->taxonomy, $identifier, $scope, null);
        $this->assertNamesFree($struct->taxonomy, $struct->parentId, $names, null, $scope);

        $this->dispatcher->dispatch(new BeforeCreateEntryEvent($struct));

        $id = $this->writer->create(
            $struct->taxonomy,
            $identifier,
            $names,
            $struct->mainLanguageCode,
            $struct->parentId,
            $this->checkDescriptions($struct->descriptions),
            $struct->imageContentId !== null && $struct->imageContentId > 0 ? $struct->imageContentId : null,
            $struct->remoteId,
            $scope,
        );

        $entry = $this->loadEntry($id);
        $this->dispatcher->dispatch(new AfterCreateEntryEvent($struct, $entry));

        return $entry;
    }

    public function updateEntry(TaxonomyEntry $entry, TaxonomyEntryUpdateStruct $struct): TaxonomyEntry
    {
        $this->requireManage($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $current = $this->loadEntry($entry->id);

        $identifier = null;
        if ($struct->identifier !== null && $struct->identifier !== $current->identifier) {
            $identifier = $this->checkIdentifier($struct->identifier);
            $this->assertIdentifierFree($current->taxonomy, $identifier, $current->scope, $current->id);
        }
        $names = null;
        if ($struct->names !== null) {
            $names = $this->checkNames($struct->names, $current->mainLanguageCode);
            $this->assertNamesFree($current->taxonomy, $current->parentId, $names, $current->id, $current->scope);
        }
        $descriptions = $struct->descriptions === null ? null : $this->checkDescriptions($struct->descriptions);

        $this->dispatcher->dispatch(new BeforeUpdateEntryEvent($current, $struct));

        if ($identifier !== null || $names !== null || $descriptions !== null || $struct->imageContentId !== null) {
            $this->writer->update($current, $identifier, $names, $descriptions, $struct->imageContentId);
        }

        $updated = $this->loadEntry($current->id);
        $this->dispatcher->dispatch(new AfterUpdateEntryEvent($current, $struct, $updated));

        return $updated;
    }

    public function moveEntry(TaxonomyEntry $entry, ?TaxonomyEntry $newParent): TaxonomyEntry
    {
        $this->requireManage($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $current = $this->loadEntry($entry->id);
        if ($newParent !== null) {
            $newParent = $this->loadEntry($newParent->id);
            if ($newParent->taxonomy !== $current->taxonomy) {
                throw new InvalidTaxonomyEntry('An entry cannot move to another taxonomy.');
            }
            if ($newParent->scope !== $current->scope) {
                throw new InvalidTaxonomyEntry('An entry cannot move to another site (scope).');
            }
            if ($newParent->id === $current->id || \in_array($current->id, $newParent->path, true)) {
                throw new InvalidTaxonomyEntry('An entry cannot move into itself or below itself.');
            }
        }
        $this->assertNamesFree($current->taxonomy, $newParent?->id, $current->names, $current->id, $current->scope);

        $this->dispatcher->dispatch(new BeforeMoveEntryEvent($current, $newParent));

        $this->writer->move($current, $newParent?->id);

        $moved = $this->loadEntry($current->id);
        $this->dispatcher->dispatch(new AfterMoveEntryEvent($current, $newParent, $moved));

        return $moved;
    }

    public function moveEntryRelativeToSibling(TaxonomyEntry $entry, TaxonomyEntry $sibling, string $position): TaxonomyEntry
    {
        if ($position !== self::MOVE_POSITION_PREV && $position !== self::MOVE_POSITION_NEXT) {
            throw new InvalidTaxonomyEntry(sprintf('The position must be "%s" or "%s".', self::MOVE_POSITION_PREV, self::MOVE_POSITION_NEXT));
        }
        $this->requireManage($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $current = $this->loadEntry($entry->id);
        $sibling = $this->loadEntry($sibling->id);
        if ($sibling->taxonomy !== $current->taxonomy) {
            throw new InvalidTaxonomyEntry('An entry cannot move to another taxonomy.');
        }
        if ($sibling->scope !== $current->scope) {
            throw new InvalidTaxonomyEntry('An entry cannot move to another site (scope).');
        }
        if ($sibling->id === $current->id) {
            throw new InvalidTaxonomyEntry('An entry cannot be put next to itself.');
        }
        if (\in_array($current->id, $sibling->path, true)) {
            throw new InvalidTaxonomyEntry('An entry cannot move into itself or below itself.');
        }
        if ($sibling->parentId !== $current->parentId) {
            $this->assertNamesFree($current->taxonomy, $sibling->parentId, $current->names, $current->id, $current->scope);
        }

        $this->dispatcher->dispatch(new BeforeMoveEntryRelativeToSiblingEvent($current, $sibling, $position));

        $siblings = $sibling->parentId === null ? $this->rootsOf($sibling->taxonomy, $sibling->scope) : $this->entries->children($this->loadEntry($sibling->parentId), true);
        $ids = [];
        foreach ($siblings as $other) {
            if ($other->id === $current->id) {
                continue;
            }
            if ($other->id === $sibling->id && $position === self::MOVE_POSITION_PREV) {
                $ids[] = $current->id;
            }
            $ids[] = $other->id;
            if ($other->id === $sibling->id && $position === self::MOVE_POSITION_NEXT) {
                $ids[] = $current->id;
            }
        }

        if ($sibling->parentId !== $current->parentId) {
            $this->writer->move($current, $sibling->parentId);
        }
        $this->writer->order($current->taxonomy, $sibling->parentId, $ids, false, $sibling->scope);

        $moved = $this->loadEntry($current->id);
        $this->dispatcher->dispatch(new AfterMoveEntryRelativeToSiblingEvent($current, $sibling, $position, $moved));

        return $moved;
    }

    public function deleteEntry(TaxonomyEntry $entry): int
    {
        $this->requireManage($entry->taxonomy, $entry->scope ?? TaxonomyTarget::NO_SCOPE);
        $current = $this->loadEntry($entry->id);
        $this->dispatcher->dispatch(new BeforeDeleteEntryEvent($current));

        $ids = $this->entries->subtreeIds($current);
        $this->writer->delete($current->id);
        // The contents that had the entries lose them (the same is done when the content is deleted from the content browser).
        $this->assignments->deleteByEntries($ids);

        $this->dispatcher->dispatch(new AfterDeleteEntryEvent($current, \count($ids)));

        return \count($ids);
    }

    /** The parent must exist and be of the taxonomy; the entry may not go under itself or under something below it. */
    private function assertParent(string $taxonomy, ?int $parentId, ?TaxonomyEntry $entry): void
    {
        if ($parentId === null) {
            return;
        }
        $parent = $this->entries->find($parentId) ?? throw new InvalidTaxonomyEntry(sprintf('The parent entry %d does not exist.', $parentId));
        if ($parent->taxonomy !== $taxonomy) {
            throw new InvalidTaxonomyEntry(sprintf('The parent %d belongs to the taxonomy "%s", not "%s".', $parent->id, $parent->taxonomy, $taxonomy));
        }
        if ($entry !== null && ($parent->id === $entry->id || \in_array($entry->id, $parent->path, true))) {
            throw new InvalidTaxonomyEntry(sprintf('The entry "%s" cannot go under itself or under something below it.', $entry->getName()));
        }
    }

    /**
     * @param array<string, string> $descriptions
     *
     * @return array<string, string> the descriptions with text, trimmed
     */
    private function checkDescriptions(array $descriptions): array
    {
        $clean = [];
        foreach ($descriptions as $language => $text) {
            $text = trim($text);
            if ($text !== '') {
                $clean[$language] = $text;
            }
        }

        return $clean;
    }

    private function assertTaxonomy(string $taxonomy): void
    {
        if (!$this->configuration->hasTaxonomy($taxonomy)) {
            throw TaxonomyNotFound::named($taxonomy);
        }
    }

    private function checkIdentifier(string $identifier): string
    {
        $identifier = trim($identifier);
        if ($identifier === '' || preg_match('/^[a-z0-9][a-z0-9_\-]*$/i', $identifier) !== 1 || \strlen($identifier) > 190) {
            throw new InvalidTaxonomyEntry(sprintf('"%s" is not a valid identifier: letters, digits, "_" and "-", 190 characters at most.', $identifier));
        }

        return $identifier;
    }

    /**
     * @param array<string, string> $names
     *
     * @return array<string, string>
     */
    private function checkNames(array $names, string $mainLanguage): array
    {
        $clean = [];
        foreach ($names as $language => $name) {
            $name = trim($name);
            if ($name !== '') {
                $clean[$language] = $name;
            }
        }
        if (!isset($clean[$mainLanguage])) {
            throw new InvalidTaxonomyEntry(sprintf('The name in the main language "%s" is required.', $mainLanguage));
        }

        return $clean;
    }

    /** Whether a read over every site has to leave out the sites the user may not read (a user with the policy, in a taxonomy that has sites). */
    private function limitedBySite(string $taxonomy): bool
    {
        return $this->permissions !== null
            && $this->configuration->isScoped($taxonomy)
            && $this->permissions->canUser('masilia_taxonomy', 'read', new TaxonomyTarget($taxonomy));
    }

    /**
     * The entries of the sites the user may read, when a list is over every site (the shared admin) and the user holds the policy, perhaps
     * for some sites only. Who does not hold it (the anonymous user of a front, a console) is not limited here: the callers check.
     *
     * @param list<TaxonomyEntry> $entries
     *
     * @return list<TaxonomyEntry>
     */
    private function onlyReadable(string $taxonomy, ?string $scope, array $entries): array
    {
        if ($scope !== null || !$this->limitedBySite($taxonomy)) {
            return $entries;
        }
        $allowed = [];

        return array_values(array_filter($entries, function (TaxonomyEntry $entry) use ($taxonomy, &$allowed): bool {
            $key = $entry->scope ?? TaxonomyTarget::NO_SCOPE;

            return $allowed[$key] ??= $this->permissions?->canUser('masilia_taxonomy', 'read', new TaxonomyTarget($taxonomy, $key)) ?? true;
        }));
    }

    /** The scope a read is for: the one asked, else the one of the current siteaccess (a front); null (every scope the user may read) in a global taxonomy or in the admin. */
    private function readScope(string $taxonomy, ?string $scope): ?string
    {
        if ($scope !== null || !$this->configuration->isScoped($taxonomy)) {
            return $scope;
        }

        return $this->scopes?->currentScope($taxonomy);
    }

    /** The scope a new entry goes in: the one of its parent, else the one asked, else the one of the current siteaccess. */
    private function writeScope(string $taxonomy, ?int $parentId, ?string $asked): ?string
    {
        if (!$this->configuration->isScoped($taxonomy)) {
            if ($asked !== null) {
                throw new InvalidTaxonomyEntry(sprintf('The taxonomy "%s" has no scopes.', $taxonomy));
            }

            return null;
        }
        if ($parentId !== null) {
            $parentScope = $this->loadEntry($parentId)->scope;
            if ($asked !== null && $asked !== $parentScope) {
                throw new InvalidTaxonomyEntry('The parent entry is in another site (scope).');
            }

            return $parentScope;
        }

        $scope = $asked ?? $this->scopes?->currentScope($taxonomy) ?? $this->onlyManageableScope($taxonomy);
        if ($scope === null || !\in_array($scope, $this->configuration->getScopes($taxonomy), true)) {
            throw new InvalidTaxonomyEntry(sprintf('The taxonomy "%s" has entries per site: say for which one (scope: %s).', $taxonomy, implode(', ', $this->configuration->getScopes($taxonomy))));
        }

        return $scope;
    }

    /** In the admin no siteaccess says the site: when the user may manage the entries of one site only, that is the site. */
    private function onlyManageableScope(string $taxonomy): ?string
    {
        if ($this->permissions === null) {
            return null;
        }
        $manageable = array_values(array_filter(
            $this->configuration->getScopes($taxonomy),
            fn (string $scope): bool => $this->permissions->canUser('masilia_taxonomy', 'manage', new TaxonomyTarget($taxonomy, $scope)),
        ));

        return \count($manageable) === 1 ? $manageable[0] : null;
    }

    /** @return list<TaxonomyEntry> the entries at the top of a scope (of the taxonomy when it has no scopes), hidden ones included */
    private function rootsOf(string $taxonomy, ?string $scope): array
    {
        return array_values(array_filter($this->entries->roots($taxonomy, true), static fn (TaxonomyEntry $entry): bool => $entry->scope === $scope));
    }

    private function assertIdentifierFree(string $taxonomy, string $identifier, ?string $scope, ?int $exceptId): void
    {
        $existing = $this->entries->findInScope($taxonomy, $identifier, $scope);
        if ($existing !== null && $existing->id !== $exceptId) {
            throw new InvalidTaxonomyEntry(sprintf('The identifier "%s" is already used in "%s".', $identifier, $taxonomy));
        }
    }

    /**
     * Two entries with the same parent may not share a name in the same language.
     *
     * @param array<string, string> $names
     */
    private function assertNamesFree(string $taxonomy, ?int $parentId, array $names, ?int $exceptId, ?string $scope = null): void
    {
        $siblings = $parentId === null ? $this->rootsOf($taxonomy, $scope) : $this->entries->children($this->loadEntry($parentId), true);
        foreach ($siblings as $sibling) {
            if ($sibling->id === $exceptId) {
                continue;
            }
            foreach ($names as $language => $name) {
                if (isset($sibling->names[$language]) && mb_strtolower($sibling->names[$language]) === mb_strtolower($name)) {
                    throw new InvalidTaxonomyEntry(sprintf('The name "%s" (%s) is already used at this level.', $name, $language));
                }
            }
        }
    }
}
