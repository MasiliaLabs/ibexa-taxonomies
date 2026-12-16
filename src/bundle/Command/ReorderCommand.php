<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use LogicException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Masilia\IbexaTaxonomies\Tree\EntryWriter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Puts the entries in a manual order: the folder of each taxonomy and every entry get their children sorted by priority, and the
 * children take the priorities 10, 20, 30… in the order they have now (or, with --by-name, in the order of their name). Run it once on
 * a taxonomy that was sorted by name; running it again changes nothing.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:reorder', description: 'Sorts the entries by priority (manual order), keeping the order they have now or sorting them by name')]
final class ReorderCommand extends Command
{
    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly EntryReader $entries,
        private readonly EntryWriter $writer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('taxonomy', null, InputOption::VALUE_REQUIRED, 'Only this taxonomy')
            ->addOption('by-name', null, InputOption::VALUE_NONE, 'Order the siblings by name instead of keeping the order they have')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count what would change');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $only = $input->getOption('taxonomy');
        if (\is_string($only) && $only !== '' && !$this->configuration->hasTaxonomy($only)) {
            $io->error(sprintf('There is no taxonomy "%s". Taxonomies: %s.', $only, implode(', ', $this->configuration->getTaxonomies())));

            return Command::INVALID;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $byName = (bool) $input->getOption('by-name');
        $total = 0;
        foreach (\is_string($only) && $only !== '' ? [$only] : $this->configuration->getTaxonomies() as $taxonomy) {
            $this->entries->purge($taxonomy);
            $changed = 0;
            // The top entries are ordered inside their own site folder: one list per scope (and the ones of no site).
            $rootScopes = $this->configuration->isScoped($taxonomy) ? [...$this->configuration->getScopes($taxonomy), null] : [null];
            $parents = [...array_map(static fn (?string $scope): array => [null, $scope], $rootScopes), ...array_map(static fn (TaxonomyEntry $entry): array => [$entry->id, $entry->scope], $this->entries->all($taxonomy, true))];
            foreach ($parents as [$parentId, $scope]) {
                $siblings = $parentId === null
                    ? array_values(array_filter($this->entries->roots($taxonomy, true), static fn (TaxonomyEntry $entry): bool => $entry->scope === $scope))
                    : $this->entries->children($this->entries->find($parentId) ?? throw new LogicException('entry vanished'), true);
                if ($byName) {
                    usort($siblings, static fn (TaxonomyEntry $a, TaxonomyEntry $b): int => mb_strtolower($a->getName()) <=> mb_strtolower($b->getName()));
                }
                $changed += $this->writer->order($taxonomy, $parentId, array_map(static fn (TaxonomyEntry $entry): int => $entry->id, $siblings), $dryRun, $scope);
            }
            $total += $changed;
            $io->writeln(sprintf('%s: %d %s.', $taxonomy, $changed, $dryRun ? 'locations would change' : 'locations changed'));
            if (!$dryRun) {
                $this->entries->purge($taxonomy);
            }
        }
        $io->success($total === 0 ? 'The entries are already in manual order.' : ($dryRun ? sprintf('%d locations to change.', $total) : sprintf('%d locations changed.', $total)));

        return Command::SUCCESS;
    }
}
