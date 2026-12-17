<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Setup\TaxonomyInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sets up a taxonomy in the repository (content type group, section, entry content type, folder, public read role); what is already
 * there is left as it is, so it can be run again. The taxonomy must be in the configuration of the bundle first: the command prints the
 * lines to add when it is not.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:install', description: 'Creates the content type, the folder (and the folder of each site), the section and the read role of a taxonomy (what is missing only)')]
final class InstallCommand extends Command
{
    public function __construct(
        private readonly TaxonomyInstaller $installer,
        private readonly TaxonomyConfigurationInterface $configuration,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('taxonomy', InputArgument::REQUIRED, 'The name of the taxonomy: lower case letters, digits and underscores (tags, categories, topics...)')
            ->addOption('label', null, InputOption::VALUE_REQUIRED, 'The label shown in the admin (default: the name, capitalised)')
            ->addOption('content-type', null, InputOption::VALUE_REQUIRED, 'The identifier of the entry content type to create, or to give the marker field to (default: taxonomy_entry_<name>)')
            ->addOption('scope', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only the folder of this site of a taxonomy that has entries per site (repeatable; default: every scope of the configuration)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only say what would be created');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $taxonomy = (string) $input->getArgument('taxonomy');
        $label = $input->getOption('label');
        $label = \is_string($label) && $label !== '' ? $label : ($this->configuration->hasTaxonomy($taxonomy) ? $this->configuration->getLabel($taxonomy) : ucfirst(str_replace('_', ' ', $taxonomy)));
        $dryRun = (bool) $input->getOption('dry-run');
        $contentType = $input->getOption('content-type');

        if (TaxonomyInstaller::isValidName($taxonomy) && !$this->configuration->hasTaxonomy($taxonomy)) {
            $io->error(sprintf('The taxonomy "%s" is not in the configuration of the bundle: add it first, then run this command again.', $taxonomy));
            $io->writeln('config/packages/masilia_ibexa_taxonomies.yaml:');
            $io->writeln(sprintf("\nmasilia_ibexa_taxonomies:\n    taxonomies:\n        %s: %s\n", $taxonomy, $label));
            if (array_filter((array) $input->getOption('scope'), is_string(...)) !== []) {
                $io->writeln(sprintf('To give a site its own branch of entries, list the taxonomy under that site: system.<site>.taxonomies: [%s]. Listed under no site, it is shared by all.', $taxonomy));
            }

            return Command::INVALID;
        }

        try {
            $steps = $this->installer->install($taxonomy, $label, $dryRun, \is_string($contentType) && $contentType !== '' ? $contentType : null, array_values(array_filter((array) $input->getOption('scope'), is_string(...))));
        } catch (InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $io->table(['Step', 'Result'], array_map(null, array_keys($steps), array_values($steps)));
        $io->success($dryRun ? 'Dry run: nothing was changed.' : 'Done.');

        return Command::SUCCESS;
    }
}
