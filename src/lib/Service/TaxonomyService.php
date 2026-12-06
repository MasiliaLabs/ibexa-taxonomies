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
    private function requireManage(): void
    {
        if ($this->permissions !== null && $this->permissions->hasAccess('masilia_taxonomy', 'manage') === false) {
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
        $this->requireManage();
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

        $id = $this->entries->insertAndRebuild($struct->taxonomy, $identifier, $struct->parentId, $struct->mainLanguageCode, $names, $struct->icon, $struct->color, $struct->remoteId);

        $entry = $this->loadEntry($id);
        $this->dispatcher->dispatch(new AfterCreateEntryEvent($struct, $entry));

        return $entry;
    }

    public function updateEntry(TaxonomyEntry $entry, TaxonomyEntryUpdateStruct $struct): TaxonomyEntry
    {
        $this->requireManage();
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

        $this->dispatcher->dispatch(new BeforeUpdateEntryEvent($current, $struct));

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
        $this->requireManage();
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
        $this->requireManage();
        $current = $this->loadEntry($entry->id);
        $this->dispatcher->dispatch(new BeforeDeleteEntryEvent($current));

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
