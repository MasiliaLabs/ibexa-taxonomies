<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Setup;

use InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Tree\EntryReader;

/**
 * Moves a taxonomy that was global to entries per site: for each site, a copy of the entries its contents use (with the entries above them),
 * in the folder of the site; the contents then use the copy. The entries that were there stay (the "legacy" entries, in no site) until they
 * are purged, so nothing is lost if the result is not the wanted one. Run it again and it finds the copies it made.
 *
 * @internal
 */
final readonly class ScopeSplitter
{
    private EntryCopier $copier;

    public function __construct(
        private EntryReader $entries,
        private TaxonomyServiceInterface $taxonomies,
        private AssignmentGateway $assignments,
        private TaxonomyConfigurationInterface $configuration,
        ?EntryCopier $copier = null,
    ) {
        $this->copier = $copier ?? new EntryCopier($taxonomies);
    }

    /**
     * @param callable(int): ?string           $scopeOf      the site of a content, null when it is in none
     * @param (callable(list<int>): void)|null $afterRepoint told the contents that now use other entries (to refresh caches and the index)
     *
     * @return array{created: array<string, int>, repointed: array<string, int>, contents: array<string, int>, unplaced: array<int, list<int>>} the entries made, the assignments changed and the contents concerned, by site; the contents in no site, by legacy entry
     */
    public function split(string $taxonomy, callable $scopeOf, bool $dryRun, ?callable $afterRepoint = null): array
    {
        if (!$this->configuration->isScoped($taxonomy)) {
            throw new InvalidArgumentException(sprintf('The taxonomy "%s" has no scopes in the configuration.', $taxonomy));
        }
        $scopes = $this->configuration->getScopes($taxonomy);
        $report = ['created' => [], 'repointed' => [], 'contents' => [], 'unplaced' => []];
        foreach ($scopes as $scope) {
            $report['created'][$scope] = $report['repointed'][$scope] = $report['contents'][$scope] = 0;
        }

        /** @var array<int, TaxonomyEntry> $legacy the entries in no site, in tree order */
        $legacy = [];
        foreach ($this->entries->all($taxonomy, true) as $entry) {
            if ($entry->scope === null) {
                $legacy[$entry->id] = $entry;
            }
        }

        // Who uses what, and from which site.
        /** @var array<int, array<string, list<int>>> $usage legacy entry => site => contents */
        $usage = [];
        /** @var array<string, array<int, true>> $needed site => the legacy entries to copy there (the used ones and what is above them) */
        $needed = [];
        foreach ($legacy as $entry) {
            $current = $this->assignments->findContentIds([$entry->id]);
            foreach ($this->assignments->contentIdsByEntry($entry->id) as $contentId) {
                $scope = $scopeOf($contentId);
                if ($scope === null || !\in_array($scope, $scopes, true)) {
                    // Only a content that uses the entry now is worth a word: the rows of old versions are left as they are.
                    if (\in_array($contentId, $current, true)) {
                        $report['unplaced'][$entry->id][] = $contentId;
                    }
                    continue;
                }
                $usage[$entry->id][$scope][] = $contentId;
                $needed[$scope][$entry->id] = true;
                foreach ($entry->path as $ancestorId) {
                    $needed[$scope][$ancestorId] = true;
                }
            }
        }

        /** @var array<string, array<int, int>> $copies site => legacy entry => the copy */
        $copies = [];
        foreach ($scopes as $scope) {
            foreach ($legacy as $entry) {
                if (!isset($needed[$scope][$entry->id])) {
                    continue;
                }
                $existing = $this->entries->findInScope($taxonomy, $entry->identifier, $scope);
                if ($existing !== null) {
                    $copies[$scope][$entry->id] = $existing->id;
                    continue;
                }
                ++$report['created'][$scope];
                if ($dryRun) {
                    $copies[$scope][$entry->id] = 0;
                    continue;
                }
                $parent = $entry->parentId === null ? null : ($copies[$scope][$entry->parentId] ?? null);
                $copies[$scope][$entry->id] = $this->copier->copy($entry, $taxonomy, $scope, $parent);
            }
        }

        $touched = [];
        foreach ($usage as $legacyId => $bySite) {
            foreach ($bySite as $scope => $contentIds) {
                $contentIds = array_values(array_unique($contentIds));
                $report['contents'][$scope] += \count($contentIds);
                if ($dryRun) {
                    $report['repointed'][$scope] += \count($contentIds);
                    continue;
                }
                $report['repointed'][$scope] += $this->assignments->repoint($legacyId, $copies[$scope][$legacyId], $contentIds);
                $touched = [...$touched, ...$contentIds];
            }
        }
        if ($afterRepoint !== null && $touched !== []) {
            $afterRepoint(array_values(array_unique($touched)));
        }

        return $report;
    }

    /**
     * Deletes the entries in no site that nothing uses any more: a branch is kept as long as one of its entries is used (by a content in no site).
     *
     * @return array{deleted: list<int>, kept: array<int, string>} the top entries deleted (with what is below them), and the ones kept with the reason
     */
    public function purge(string $taxonomy, bool $dryRun): array
    {
        if (!$this->configuration->isScoped($taxonomy)) {
            throw new InvalidArgumentException(sprintf('The taxonomy "%s" has no scopes in the configuration.', $taxonomy));
        }
        $deleted = [];
        $kept = [];
        foreach ($this->entries->roots($taxonomy, true) as $root) {
            if ($root->scope !== null) {
                continue;
            }
            $used = array_values(array_filter($this->entries->subtreeIds($root), fn (int $id): bool => $this->assignments->findContentIds([$id]) !== []));
            if ($used !== []) {
                $kept[$root->id] = sprintf('still used by contents in no site (entries %s)', implode(', ', $used));
                continue;
            }
            $deleted[] = $root->id;
            if (!$dryRun) {
                $this->taxonomies->deleteEntry($root);
            }
        }

        return ['deleted' => $deleted, 'kept' => $kept];
    }
}
