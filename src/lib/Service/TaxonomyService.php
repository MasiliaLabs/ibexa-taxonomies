<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Service;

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
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Masilia\IbexaTaxonomies\Tree\EntryWriter;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The entries of the taxonomies. An entry is a content item: it is read from the content tree (EntryReader) and changed through its
 * content (EntryWriter). Its id is the id of its content. What this class adds is what a content does not know: the rules of a
 * taxonomy (identifier and names free, the parent in the same taxonomy), who may manage it, the events and the assignments.
 *
 * @internal
 */
final class TaxonomyService implements TaxonomyServiceInterface
{
    public function __construct(
        private readonly EntryReader $entries,
        private readonly EntryWriter $writer,
        private readonly AssignmentGateway $assignments,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly ?PermissionResolver $permissions = null,
    ) {
    }

    public function loadEntry(int $id): TaxonomyEntry
    {
        return $this->entries->find($id) ?? throw TaxonomyEntryNotFound::withId($id);
    }

    /** The manage policy, with its Taxonomy limitation, for this taxonomy (a service run without a user, such as a test, is not checked). */
    private function requireManage(string $taxonomy): void
    {
        if ($this->permissions !== null && !$this->permissions->canUser('masilia_taxonomy', 'manage', new TaxonomyTarget($taxonomy))) {
            throw new UnauthorizedException('masilia_taxonomy', 'manage');
        }
    }

    public function loadEntryByContentId(int $contentId): TaxonomyEntry
    {
        return $this->loadEntry($contentId);
    }

    public function loadEntryByIdentifier(string $taxonomy, string $identifier): TaxonomyEntry
    {
        return $this->entries->findByIdentifier($taxonomy, $identifier) ?? throw TaxonomyEntryNotFound::withIdentifier($taxonomy, $identifier);
    }

    public function loadEntryByRemoteId(string $remoteId): TaxonomyEntry
    {
        return $this->entries->findByRemoteId($remoteId) ?? throw new TaxonomyEntryNotFound(sprintf('No taxonomy entry has the remote id "%s".', $remoteId));
    }

    public function loadEntries(array $ids): array
    {
        return $this->entries->findMany($ids);
    }

    public function loadRoots(string $taxonomy, bool $includeHidden = false): array
    {
        $this->assertTaxonomy($taxonomy);

        return $this->entries->roots($taxonomy, $includeHidden);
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

    public function loadAllEntries(string $taxonomy, int $offset = 0, ?int $limit = null, bool $includeHidden = false): array
    {
        $this->assertTaxonomy($taxonomy);

        return array_slice($this->entries->all($taxonomy, $includeHidden), $offset, $limit);
    }

    public function countAllEntries(string $taxonomy, bool $includeHidden = false): int
    {
        $this->assertTaxonomy($taxonomy);

        return $this->entries->count($taxonomy, $includeHidden);
    }

    public function getPath(TaxonomyEntry $entry): array
    {
        $ancestors = $this->entries->findMany($entry->path);

        return [...array_map(static fn (int $id): TaxonomyEntry => $ancestors[$id], array_values(array_filter($entry->path, static fn (int $id): bool => isset($ancestors[$id])))), $entry];
    }

    public function createEntry(TaxonomyEntryCreateStruct $struct): TaxonomyEntry
    {
        $this->requireManage($struct->taxonomy);
        $this->assertTaxonomy($struct->taxonomy);
        $identifier = $this->checkIdentifier($struct->identifier);
        $names = $this->checkNames($struct->names, $struct->mainLanguageCode);
        $this->assertParent($struct->taxonomy, $struct->parentId, null);
        $this->assertIdentifierFree($struct->taxonomy, $identifier, null);
        $this->assertNamesFree($struct->taxonomy, $struct->parentId, $names, null);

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
        );

        $entry = $this->loadEntry($id);
        $this->dispatcher->dispatch(new AfterCreateEntryEvent($struct, $entry));

        return $entry;
    }

    public function updateEntry(TaxonomyEntry $entry, TaxonomyEntryUpdateStruct $struct): TaxonomyEntry
    {
        $this->requireManage($entry->taxonomy);
        $current = $this->loadEntry($entry->id);

        $identifier = null;
        if ($struct->identifier !== null && $struct->identifier !== $current->identifier) {
            $identifier = $this->checkIdentifier($struct->identifier);
            $this->assertIdentifierFree($current->taxonomy, $identifier, $current->id);
        }
        $names = null;
        if ($struct->names !== null) {
            $names = $this->checkNames($struct->names, $current->mainLanguageCode);
            $this->assertNamesFree($current->taxonomy, $current->parentId, $names, $current->id);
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
        $this->requireManage($entry->taxonomy);
        $current = $this->loadEntry($entry->id);
        if ($newParent !== null) {
            $newParent = $this->loadEntry($newParent->id);
            if ($newParent->taxonomy !== $current->taxonomy) {
                throw new InvalidTaxonomyEntry('An entry cannot move to another taxonomy.');
            }
            if ($newParent->id === $current->id || \in_array($current->id, $newParent->path, true)) {
                throw new InvalidTaxonomyEntry('An entry cannot move into itself or below itself.');
            }
        }
        $this->assertNamesFree($current->taxonomy, $newParent?->id, $current->names, $current->id);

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
        $this->requireManage($entry->taxonomy);
        $current = $this->loadEntry($entry->id);
        $sibling = $this->loadEntry($sibling->id);
        if ($sibling->taxonomy !== $current->taxonomy) {
            throw new InvalidTaxonomyEntry('An entry cannot move to another taxonomy.');
        }
        if ($sibling->id === $current->id) {
            throw new InvalidTaxonomyEntry('An entry cannot be put next to itself.');
        }
        if (\in_array($current->id, $sibling->path, true)) {
            throw new InvalidTaxonomyEntry('An entry cannot move into itself or below itself.');
        }
        if ($sibling->parentId !== $current->parentId) {
            $this->assertNamesFree($current->taxonomy, $sibling->parentId, $current->names, $current->id);
        }

        $this->dispatcher->dispatch(new BeforeMoveEntryRelativeToSiblingEvent($current, $sibling, $position));

        $siblings = $sibling->parentId === null ? $this->entries->roots($sibling->taxonomy, true) : $this->entries->children($this->loadEntry($sibling->parentId), true);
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
        $this->writer->order($current->taxonomy, $sibling->parentId, $ids);

        $moved = $this->loadEntry($current->id);
        $this->dispatcher->dispatch(new AfterMoveEntryRelativeToSiblingEvent($current, $sibling, $position, $moved));

        return $moved;
    }

    public function deleteEntry(TaxonomyEntry $entry): int
    {
        $this->requireManage($entry->taxonomy);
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

    private function assertIdentifierFree(string $taxonomy, string $identifier, ?int $exceptId): void
    {
        $existing = $this->entries->findByIdentifier($taxonomy, $identifier);
        if ($existing !== null && $existing->id !== $exceptId) {
            throw new InvalidTaxonomyEntry(sprintf('The identifier "%s" is already used in "%s".', $identifier, $taxonomy));
        }
    }

    /**
     * Two entries with the same parent may not share a name in the same language.
     *
     * @param array<string, string> $names
     */
    private function assertNamesFree(string $taxonomy, ?int $parentId, array $names, ?int $exceptId): void
    {
        $siblings = $parentId === null ? $this->entries->roots($taxonomy, true) : $this->entries->children($this->loadEntry($parentId), true);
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
