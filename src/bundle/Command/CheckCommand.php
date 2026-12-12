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
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;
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
 * of a taxonomy. Read through the location tree and the repository, not the search index. With --fix it removes the assignments that
 * point to nothing (the only thing that is safe to change by itself: the rest is for an editor to decide).
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:check', description: 'Checks the contents of the taxonomy folders and the assignments, lists what is wrong (--fix removes dangling assignments)')]
final class CheckCommand extends Command
{
    private const int PAGE = 200;

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EntryTypeResolver $entryTypes,
        private readonly AssignmentGateway $assignments,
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

        $problems = $this->checkMarkers();
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            // A taxonomy with no marked content type has no entries to look at: checkMarkers said so.
            if ($this->configuration->hasEntryType($taxonomy)) {
                $problems = [...$problems, ...$this->checkTaxonomy($taxonomy, $entryContents)];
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

        foreach ($problems as $problem) {
            $io->writeln('- '.$problem);
        }
        if ($problems === []) {
            $io->success('The taxonomies are consistent.');

            return Command::SUCCESS;
        }
        $io->warning(sprintf('%d problem%s found%s.', \count($problems), \count($problems) === 1 ? '' : 's', (bool) $input->getOption('fix') && $dangling !== [] ? ' (the dangling assignments are removed)' : ''));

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
     * @param array<int, true> $entryContents
     *
     * @return list<string>
     */
    private function checkTaxonomy(string $taxonomy, array &$entryContents): array
    {
        return $this->repository->sudo(function () use ($taxonomy, &$entryContents): array {
            $folder = $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy));
            $type = $this->contentTypeService->loadContentTypeByIdentifier($this->configuration->getContentType($taxonomy));
            $identifierField = $this->configuration->getFieldMapping($taxonomy)['identifier'];
            $problems = [];
            /** @var array<string, int> $seen identifier => content id */
            $seen = [];

            $this->walk($folder, function (Location $location) use ($taxonomy, $folder, $type, $identifierField, &$problems, &$seen, &$entryContents): bool {
                $info = $location->getContentInfo();
                if ($info->contentTypeId !== $type->id) {
                    $problems[] = sprintf('%s: content %d "%s" is not of the type "%s"', $taxonomy, $info->id, $info->name, $type->identifier);

                    return false;
                }
                $entryContents[$info->id] = true;

                $identifier = trim((string) $this->contentService->loadContent($info->id)->getFieldValue($identifierField));
                if ($identifier === '') {
                    $problems[] = sprintf('%s: entry %d "%s" has no identifier', $taxonomy, $info->id, $info->name);
                } elseif (isset($seen[$identifier])) {
                    $problems[] = sprintf('%s: entries %d and %d share the identifier "%s"', $taxonomy, $seen[$identifier], $info->id, $identifier);
                } else {
                    $seen[$identifier] = $info->id;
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
