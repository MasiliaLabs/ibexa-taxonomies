<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Service;

use Masilia\Contracts\IbexaTaxonomies\Event\AfterCreateEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterDeleteEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterMoveEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\AfterUpdateEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeCreateEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeDeleteEntryEvent;
use Masilia\Contracts\IbexaTaxonomies\Event\BeforeMoveEntryEvent;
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
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/** @internal */
final class TaxonomyService implements TaxonomyServiceInterface
{
    public function __construct(
        private readonly EntryGateway $entries,
        private readonly AssignmentGateway $assignments,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly ?PermissionResolver $permissions = null,
        private readonly ?TagAwareCacheInterface $cache = null,
        private readonly ?EntryContentWriterInterface $contents = null,
    ) {
    }

    public function loadEntry(int $id): TaxonomyEntry
    {
        if ($this->cache === null) {
            return $this->entries->findById($id) ?? throw TaxonomyEntryNotFound::withId($id);
        }

        // Cached with the tag masilia-taxonomy-entry-<id>; a change of the entry (or of its subtree, for a move or a delete) purges it.
        return $this->cache->get('masilia-taxonomy-entry-'.$id, function (ItemInterface $item) use ($id): TaxonomyEntry {
            $item->tag(['masilia-taxonomy-entry-'.$id]);

            return $this->entries->findById($id) ?? throw TaxonomyEntryNotFound::withId($id);
        });
    }

    /** @param list<int> $ids */
    private function purge(array $ids): void
    {
        $this->cache?->invalidateTags(array_map(static fn (int $id): string => 'masilia-taxonomy-entry-'.$id, $ids));
    }

    /** Whoever changes the entries must have masilia_taxonomy/manage (a service run without a user, such as a test, is not checked). */
    /** The manage policy, with its Taxonomy limitation, for this taxonomy. */
    private function requireManage(string $taxonomy): void
    {
        if ($this->permissions !== null && !$this->permissions->canUser('masilia_taxonomy', 'manage', new TaxonomyTarget($taxonomy))) {
            throw new UnauthorizedException('masilia_taxonomy', 'manage');
        }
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
        return $this->entries->findByIds($ids);
    }

    public function loadRoots(string $taxonomy): array
    {
        $this->assertTaxonomy($taxonomy);

        return $this->entries->findChildren($taxonomy, null);
    }

    public function loadChildren(TaxonomyEntry $entry): array
    {
        return $this->entries->findChildren($entry->taxonomy, $entry->id);
    }

    public function loadDescendants(TaxonomyEntry $entry): array
    {
        return $this->entries->findDescendants($entry);
    }

    public function loadAllEntries(string $taxonomy, int $offset = 0, ?int $limit = null): array
    {
        $this->assertTaxonomy($taxonomy);

        return $this->entries->findAll($taxonomy, $offset, $limit);
    }

    public function countAllEntries(string $taxonomy): int
    {
        $this->assertTaxonomy($taxonomy);

        return $this->entries->count($taxonomy);
    }

    public function getPath(TaxonomyEntry $entry): array
    {
        $ancestors = $this->entries->findByIds($entry->path);

        return [...array_map(static fn (int $id): TaxonomyEntry => $ancestors[$id], array_values(array_filter($entry->path, static fn (int $id): bool => isset($ancestors[$id])))), $entry];
    }

    public function createEntry(TaxonomyEntryCreateStruct $struct): TaxonomyEntry
    {
        $this->requireManage($struct->taxonomy);
        $this->assertTaxonomy($struct->taxonomy);
        $identifier = $this->checkIdentifier($struct->identifier);
        $names = $this->checkNames($struct->names, $struct->mainLanguageCode);

        if ($struct->parentId !== null) {
            $parent = $this->loadEntry($struct->parentId);
            if ($parent->taxonomy !== $struct->taxonomy) {
                throw new InvalidTaxonomyEntry(sprintf('The parent %d belongs to the taxonomy "%s", not "%s".', $parent->id, $parent->taxonomy, $struct->taxonomy));
            }
        }
        $this->assertIdentifierFree($struct->taxonomy, $identifier, null);
        $this->assertNamesFree($struct->taxonomy, $struct->parentId, $names, null);

        $this->dispatcher->dispatch(new BeforeCreateEntryEvent($struct));

        $descriptions = $this->checkDescriptions($struct->descriptions);
        $imageContentId = $struct->imageContentId !== null && $struct->imageContentId > 0 ? $struct->imageContentId : null;

        if ($this->contents !== null) {
            // The entry is a content: publishing it makes the row (ContentEventsSubscriber), which is then given what is not a field.
            $made = $this->contents->create($struct->taxonomy, $identifier, $names, $struct->mainLanguageCode, $struct->parentId, $descriptions, $imageContentId, $struct->icon, $struct->color);
            $row = $this->entries->findByContentId($made['contentId']) ?? throw new \LogicException(sprintf('The content %d was published but no entry follows it.', $made['contentId']));
            $extra = $made['rowValues'];
            if ($struct->remoteId !== null) {
                $extra['remote_id'] = $struct->remoteId;
            }
            if ($extra !== []) {
                $this->entries->update($row->id, $extra);
                $this->purge([$row->id]);
            }

            return $this->loadEntry($row->id);
        }

        $id = $this->entries->insertAndRebuild($struct->taxonomy, $identifier, $struct->parentId, $struct->mainLanguageCode, $names, $struct->icon, $struct->color, $struct->remoteId, $descriptions, $imageContentId);

        $entry = $this->loadEntry($id);
        $this->dispatcher->dispatch(new AfterCreateEntryEvent($struct, $entry));

        return $entry;
    }

    public function updateEntry(TaxonomyEntry $entry, TaxonomyEntryUpdateStruct $struct): TaxonomyEntry
    {
        $this->requireManage($entry->taxonomy);
        $current = $this->loadEntry($entry->id);
        $values = [];

        if ($struct->identifier !== null && $struct->identifier !== $current->identifier) {
            $identifier = $this->checkIdentifier($struct->identifier);
            $this->assertIdentifierFree($current->taxonomy, $identifier, $current->id);
            $values['identifier'] = $identifier;
        }
        if ($struct->names !== null) {
            $names = $this->checkNames($struct->names, $current->mainLanguageCode);
            $this->assertNamesFree($current->taxonomy, $current->parentId, $names, $current->id);
            $values['names'] = $names;
        }
        if ($struct->icon !== null) {
            $values['icon'] = $struct->icon === '' ? null : $struct->icon;
        }
        if ($struct->color !== null) {
            $values['color'] = $struct->color === '' ? null : $struct->color;
        }
        if ($struct->descriptions !== null) {
            $values['descriptions'] = $this->checkDescriptions($struct->descriptions);
        }
        if ($struct->imageContentId !== null) {
            $values['image_content_id'] = $struct->imageContentId > 0 ? $struct->imageContentId : null;
        }

        $this->dispatcher->dispatch(new BeforeUpdateEntryEvent($current, $struct));

        if ($this->contents !== null && $current->contentId !== null) {
            // The change is made in the content; publishing it updates the row and sends the After events (ContentEventsSubscriber).
            if ($values !== []) {
                $rowValues = $this->contents->update($current, $values['identifier'] ?? null, $values['names'] ?? null, $values['descriptions'] ?? null, $struct->imageContentId, $struct->icon, $struct->color);
                if ($rowValues !== []) {
                    $this->entries->update($current->id, $rowValues);
                    $this->purge([$current->id]);
                }
            }

            return $this->loadEntry($current->id);
        }

        if ($values !== []) {
            $this->entries->transactional(function () use ($current, $values): void {
                $this->entries->update($current->id, $values);
                // The siblings are ordered by name.
                $this->entries->rebuild($current->taxonomy);
            });
            $this->purge([$current->id]);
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
            if ($newParent->id === $current->id || in_array($current->id, $newParent->path, true)) {
                throw new InvalidTaxonomyEntry('An entry cannot move into itself or below itself.');
            }
        }
        $this->assertNamesFree($current->taxonomy, $newParent?->id, $current->names, $current->id);

        $this->dispatcher->dispatch(new BeforeMoveEntryEvent($current, $newParent));

        if ($this->contents !== null && $current->contentId !== null) {
            // The parent is a field of the content: publishing it moves the row (ContentEventsSubscriber).
            $this->contents->setParent($current, $newParent?->id);

            return $this->loadEntry($current->id);
        }

        $this->entries->transactional(function () use ($current, $newParent): void {
            $this->entries->update($current->id, ['parent_id' => $newParent?->id]);
            $this->entries->rebuild($current->taxonomy);
        });
        // The level and the path of everything below the entry change too.
        $this->purge($this->entries->findSubtreeIds($current->id));

        $moved = $this->loadEntry($current->id);
        $this->dispatcher->dispatch(new AfterMoveEntryEvent($current, $newParent, $moved));

        return $moved;
    }

    public function deleteEntry(TaxonomyEntry $entry): int
    {
        $this->requireManage($entry->taxonomy);
        $current = $this->loadEntry($entry->id);
        $this->dispatcher->dispatch(new BeforeDeleteEntryEvent($current));

        $ids = $this->entries->findSubtreeIds($current->id);
        $total = \count($ids);

        if ($this->contents !== null) {
            // The contents go first and the rows follow (ContentEventsSubscriber, which also sends the After event for them).
            foreach ($this->entries->findByIds($ids) as $doomed) {
                if ($doomed->contentId === null || $this->entries->findById($doomed->id) === null) {
                    continue;
                }
                try {
                    $this->contents->delete($doomed->contentId);
                } catch (NotFoundException) {
                    // Gone with the content of its parent.
                }
            }
            // What is left has no content: it is removed below.
            $ids = array_values(array_intersect($ids, array_keys($this->entries->findByIds($ids))));
            if ($ids === []) {
                $this->purge($this->entries->findSubtreeIds($current->id));

                return $total;
            }
        }

        $this->entries->transactional(function () use ($ids, $current): void {
            $this->assignments->deleteByEntries($ids);
            $this->entries->delete($ids);
            $this->entries->rebuild($current->taxonomy);
        });
        $this->purge($ids);

        $this->dispatcher->dispatch(new AfterDeleteEntryEvent($current, \count($ids)));

        return $total;
    }

    /**
     * Ties an entry that has no content to the content that is being made for it (masilia:taxonomies:create-contents), so that
     * publishing the content updates the row instead of adding another one.
     *
     * @internal
     */
    public function linkContent(int $entryId, int $contentId): void
    {
        $this->entries->update($entryId, ['content_id' => $contentId]);
        $this->purge([$entryId]);
    }

    /**
     * The row of the entry whose content is $contentId, made or brought up to date from what the content says (identifier, names,
     * main language, parent). Called when the content is published: who may publish the content may do it, so the permission
     * masilia_taxonomy/manage is not asked here.
     *
     * @internal for the synchronisation with the contents (ContentSynchronizer)
     *
     * @param array<string, string> $names
     * @param array{descriptions?: array<string, string>, image_content_id?: ?int, icon?: ?string, color?: ?string} $attributes what the fields of the content give to the row; a key is there only when the content type has that field
     *
     * @throws InvalidTaxonomyEntry
     */
    public function upsertFromContent(int $contentId, string $taxonomy, string $identifier, array $names, string $mainLanguage, ?int $parentId, array $attributes = []): TaxonomyEntry
    {
        $this->assertTaxonomy($taxonomy);
        $identifier = $this->checkIdentifier($identifier);
        $names = $this->checkNames($names, $mainLanguage);
        $this->assertParent($taxonomy, $parentId, null);

        $current = $this->entries->findByContentId($contentId);
        if ($current === null) {
            $this->assertIdentifierFree($taxonomy, $identifier, null);
            $id = $this->entries->insertAndRebuild($taxonomy, $identifier, $parentId, $mainLanguage, $names, $attributes['icon'] ?? null, $attributes['color'] ?? null, null, $attributes['descriptions'] ?? [], $attributes['image_content_id'] ?? null, $contentId);
            $entry = $this->loadEntry($id);
            $this->dispatcher->dispatch(new AfterCreateEntryEvent(new TaxonomyEntryCreateStruct($taxonomy, $identifier, $names, $mainLanguage, $parentId), $entry));

            return $entry;
        }

        $this->assertIdentifierFree($current->taxonomy, $identifier, $current->id);
        $this->assertParent($current->taxonomy, $parentId, $current);

        $values = [];
        if ($identifier !== $current->identifier) {
            $values['identifier'] = $identifier;
        }
        if ($names !== $current->names) {
            $values['names'] = $names;
        }
        if ($mainLanguage !== $current->mainLanguageCode) {
            $values['main_language'] = $mainLanguage;
        }
        foreach (['descriptions' => $current->descriptions, 'image_content_id' => $current->imageContentId, 'icon' => $current->icon, 'color' => $current->color] as $column => $now) {
            if (\array_key_exists($column, $attributes) && $attributes[$column] !== $now) {
                $values[$column] = $attributes[$column];
            }
        }
        $moved = $parentId !== $current->parentId;
        if ($moved) {
            $values['parent_id'] = $parentId;
        }
        if ($values === []) {
            return $current;
        }

        $this->entries->transactional(function () use ($current, $values): void {
            $this->entries->update($current->id, $values);
            $this->entries->rebuild($current->taxonomy);
        });
        // A move changes the level and the path of everything below the entry; a rename only the entry.
        $this->purge($moved ? $this->entries->findSubtreeIds($current->id) : [$current->id]);

        $updated = $this->loadEntry($current->id);
        $this->dispatcher->dispatch(new AfterUpdateEntryEvent($current, new TaxonomyEntryUpdateStruct($identifier, $names), $updated));
        if ($moved) {
            $this->dispatcher->dispatch(new AfterMoveEntryEvent($current, $parentId === null ? null : $this->loadEntry($parentId), $updated));
        }

        return $updated;
    }

    /**
     * Whether the content is the content of an entry that can be published as it is: the identifier is free, the parent is of the
     * taxonomy and is not the entry or something below it. The same rules as upsertFromContent, without writing.
     *
     * @internal for the synchronisation with the contents
     *
     * @throws InvalidTaxonomyEntry
     */
    public function checkContentEntry(?int $contentId, string $taxonomy, string $identifier, ?int $parentId): void
    {
        $this->assertTaxonomy($taxonomy);
        $identifier = $this->checkIdentifier($identifier);
        $current = $contentId === null ? null : $this->entries->findByContentId($contentId);
        $this->assertIdentifierFree($taxonomy, $identifier, $current?->id);
        $this->assertParent($taxonomy, $parentId, $current);
    }

    /**
     * Removes the row of the entry whose content is $contentId, and what is below it (the contents of the descendants are the caller's).
     *
     * @internal for the synchronisation with the contents
     */
    public function removeForContent(int $contentId): int
    {
        $current = $this->entries->findByContentId($contentId);
        if ($current === null) {
            return 0;
        }

        // The content is already gone: the Before event was sent by the service that asked for the deletion.
        $ids = $this->entries->findSubtreeIds($current->id);
        $this->entries->transactional(function () use ($ids, $current): void {
            $this->assignments->deleteByEntries($ids);
            $this->entries->delete($ids);
            $this->entries->rebuild($current->taxonomy);
        });
        $this->purge($ids);
        $this->dispatcher->dispatch(new AfterDeleteEntryEvent($current, \count($ids)));

        return \count($ids);
    }

    /** The parent must exist, be of the taxonomy, and not be the entry itself or one of its descendants. */
    private function assertParent(string $taxonomy, ?int $parentId, ?TaxonomyEntry $entry): void
    {
        if ($parentId === null) {
            return;
        }
        $parent = $this->entries->findById($parentId) ?? throw new InvalidTaxonomyEntry(sprintf('The parent entry %d does not exist.', $parentId));
        if ($parent->taxonomy !== $taxonomy) {
            throw new InvalidTaxonomyEntry(sprintf('The parent "%s" belongs to the taxonomy "%s", not "%s".', $parent->getName(), $parent->taxonomy, $taxonomy));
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
        foreach ($this->entries->findChildren($taxonomy, $parentId) as $sibling) {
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
