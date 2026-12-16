<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use Closure;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerFields;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
use Masilia\IbexaTaxonomies\Persistence\EntryParentGateway;
use Masilia\IbexaTaxonomies\Scope\ScopeFolders;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Tree\EntryTypeResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks that the contents under the folder of each taxonomy are the entries a taxonomy needs: only contents of its entry type, each
 * with an identifier that no other entry has, each with one location; and that no assignment points to something that is not an entry
 * of a taxonomy; and that the parent that the marker field of an entry holds is the one the location tree says. Read through the location
 * tree and the repository, not the search index. With --fix it removes the assignments that point to nothing and rewrites a parent that is
 * not the one of the tree (the tree is the truth); the rest is for an editor to decide.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:check', description: 'Checks the contents of the taxonomy folders, the parents of the entries and the assignments, lists what is wrong (--fix removes dangling assignments and rewrites wrong parents)')]
final class CheckCommand extends Command
{
    private const int PAGE = 200;

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EntryTypeResolver $entryTypes,
        private readonly AssignmentGateway $assignments,
        private readonly EntryParentGateway $parents,
        private readonly EntryReindexer $reindexer,
        private readonly ScopeFolders $scopeFolders,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly LocationService $locationService,
        private readonly Repository $repository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('fix', null, InputOption::VALUE_NONE, 'Remove the assignments that point to nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var array<int, true> $entryContents the ids of the contents seen as entries */
        $entryContents = [];

        /** @var array<int, int|null> $wrongParents the parent the tree says, by content id, for the entries whose marker holds another */
        $wrongParents = [];
        $storedParents = $this->parents->findAll();

        $problems = $this->checkMarkers();
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            // A taxonomy with no marked content type has no entries to look at: checkMarkers said so.
            if ($this->configuration->hasEntryType($taxonomy)) {
                $problems = [...$problems, ...$this->checkTaxonomy($taxonomy, $entryContents, $storedParents, $wrongParents)];
            }
        }

        $dangling = [];
        foreach ($this->assignments->findDistinctEntryIds() as $id) {
            if (!$this->isEntry($id, $entryContents)) {
                $dangling[] = $id;
                $problems[] = sprintf('assignments point to %d, which is not an entry of a taxonomy', $id);
            }
        }
        if ((bool) $input->getOption('fix') && $dangling !== []) {
            $this->assignments->deleteByEntries($dangling);
            $io->writeln(sprintf('Removed the assignments of %d missing entries.', \count($dangling)));
        }
        if ((bool) $input->getOption('fix') && $wrongParents !== []) {
            foreach ($wrongParents as $contentId => $parent) {
                $this->parents->update($contentId, $parent);
            }
            $this->reindexer->reindexContents(array_keys($wrongParents));
            $io->writeln(sprintf('Rewrote the parent of %d entries from the tree.', \count($wrongParents)));
        }

        foreach ($problems as $problem) {
            $io->writeln('- '.$problem);
        }
        if ($problems === []) {
            $io->success('The taxonomies are consistent.');

            return Command::SUCCESS;
        }
        $io->warning(sprintf('%d problem%s found%s.', \count($problems), \count($problems) === 1 ? '' : 's', (bool) $input->getOption('fix') && ($dangling !== [] || $wrongParents !== []) ? ' (fixed)' : ''));

        return Command::FAILURE;
    }

    /** @return list<string> the marker fields that say nothing, or too much */
    private function checkMarkers(): array
    {
        $problems = [];
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            if (!$this->configuration->hasEntryType($taxonomy)) {
                $problems[] = sprintf('%s: no content type carries the field "masilia_taxonomy_entry" for it (not installed: masilia:taxonomies:install %s)', $taxonomy, $taxonomy);
            }
        }
        foreach ($this->entryTypes->map() as $taxonomy => $types) {
            if (!$this->configuration->hasTaxonomy($taxonomy)) {
                $problems[] = sprintf('the content type%s "%s" carr%s the marker of the taxonomy "%s", which is not configured', \count($types) > 1 ? 's' : '', implode('", "', $types), \count($types) > 1 ? 'y' : 'ies', $taxonomy);
            } elseif (\count($types) > 1) {
                $problems[] = sprintf('%s: more than one content type holds its entries ("%s"): a taxonomy has one', $taxonomy, implode('", "', $types));
            }
        }

        return $problems;
    }

    /**
     * @param array<int, true>     $entryContents
     * @param array<int, int|null> $storedParents the parent in the marker field of each entry content
     * @param array<int, int|null> $wrongParents  filled with the parent the tree says for the entries whose marker holds another
     *
     * @return list<string>
     */
    private function checkTaxonomy(string $taxonomy, array &$entryContents, array $storedParents, array &$wrongParents): array
    {
        return $this->repository->sudo(function () use ($taxonomy, &$entryContents, $storedParents, &$wrongParents): array {
            $folder = $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy));
            $type = $this->contentTypeService->loadContentTypeByIdentifier($this->configuration->getContentType($taxonomy));
            $scoped = $this->configuration->isScoped($taxonomy);
            $scopeFolderIds = array_values($this->scopeFolders->locationIds($taxonomy));
            $problems = [];
            /** @var array<string, int> $seen scope and identifier => content id (an identifier is free in its scope) */
            $seen = [];
            /** @var array<int, int> $contentOfLocation the content of each location seen, to find the parent entry of the next ones */
            $contentOfLocation = [];

            $this->walk($folder, function (Location $location) use ($taxonomy, $folder, $type, $scoped, $scopeFolderIds, $storedParents, &$problems, &$seen, &$entryContents, &$wrongParents, &$contentOfLocation): bool {
                // The folder of a site (a scope) is not an entry: what is below it is.
                if ($scoped && \in_array($location->id, $scopeFolderIds, true)) {
                    return true;
                }

                $info = $location->getContentInfo();
                if ($info->contentTypeId !== $type->id) {
                    $problems[] = sprintf('%s: content %d "%s" is not of the type "%s"', $taxonomy, $info->id, $info->name, $type->identifier);

                    return false;
                }
                $entryContents[$info->id] = true;
                $contentOfLocation[$location->id] = $info->id;

                $scope = $this->scopeFolders->scopeOfPath($taxonomy, $location->pathString);
                if ($scoped && $scope === null) {
                    $problems[] = sprintf('%s: entry %d "%s" is in no site folder (the taxonomy has entries per site: masilia:taxonomies:split-by-scope)', $taxonomy, $info->id, $info->name);
                }

                // The copy of the parent in the marker is the one of the tree: none below the folder of the taxonomy or of a site (an entry with
                // no marker value yet is reported by its identifier).
                $topLevel = $location->parentLocationId === $folder->id || \in_array($location->parentLocationId, $scopeFolderIds, true);
                $expected = $topLevel ? null : ($contentOfLocation[$location->parentLocationId] ?? null);
                if (\array_key_exists($info->id, $storedParents) && $storedParents[$info->id] !== $expected) {
                    $wrongParents[$info->id] = $expected;
                    $problems[] = sprintf('%s: entry %d "%s" holds the parent %s in its marker, the tree says %s', $taxonomy, $info->id, $info->name, $storedParents[$info->id] ?? 'none', $expected ?? 'none');
                }

                $identifier = trim(EntryMarkerFields::valueOf($this->contentService->loadContent($info->id))->identifier);
                $key = ($scope ?? '').'|'.$identifier;
                if ($identifier === '') {
                    $problems[] = sprintf('%s: entry %d "%s" has no identifier', $taxonomy, $info->id, $info->name);
                } elseif (isset($seen[$key])) {
                    $problems[] = sprintf('%s: entries %d and %d share the identifier "%s"%s', $taxonomy, $seen[$key], $info->id, $identifier, $scope === null ? '' : ' in the site "'.$scope.'"');
                } else {
                    $seen[$key] = $info->id;
                }

                $locations = [...$this->locationService->loadLocations($info)];
                $outside = array_filter($locations, static fn (Location $other): bool => !str_starts_with($other->pathString, $folder->pathString));
                foreach ($outside as $other) {
                    $problems[] = sprintf('%s: entry %d "%s" also has a location outside its taxonomy (%s)', $taxonomy, $info->id, $info->name, $other->pathString);
                }
                if ($outside === [] && \count($locations) > 1) {
                    $problems[] = sprintf('%s: entry %d "%s" has more than one location', $taxonomy, $info->id, $info->name);
                }

                return true;
            });

            return $problems;
        });
    }

    /**
     * Calls $visit for each location below $parent, depth first; the children of a location for which it returns false are not visited.
     *
     * @param Closure(Location): bool $visit
     */
    private function walk(Location $parent, Closure $visit): void
    {
        for ($offset = 0;; $offset += self::PAGE) {
            $page = $this->locationService->loadLocationChildren($parent, $offset, self::PAGE)->locations;
            foreach ($page as $location) {
                if ($visit($location)) {
                    $this->walk($location, $visit);
                }
            }
            if (\count($page) < self::PAGE) {
                return;
            }
        }
    }

    /** @param array<int, true> $entryContents */
    private function isEntry(int $id, array $entryContents): bool
    {
        if (isset($entryContents[$id])) {
            return true;
        }
        try {
            $info = $this->repository->sudo(fn () => $this->contentService->loadContentInfo($id));
            $type = $this->repository->sudo(fn () => $this->contentTypeService->loadContentType($info->contentTypeId));
        } catch (NotFoundException) {
            return false;
        }

        // A content of an entry type that is outside the folder still counts, but not one that is in the trash (it has no location).
        return $info->mainLocationId !== null && $this->configuration->getTaxonomyOfContentType($type->identifier) !== null;
    }
}
