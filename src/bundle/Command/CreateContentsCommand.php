<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\UserService;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;
use Masilia\IbexaTaxonomies\Service\EntryContentWriter;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Gives a content item to every entry that has none (the entries made before they were contents). The entries keep their ids, so
 * the assignments, the search criteria and the landing addresses do not change. Safe to run again: it only takes entries without content.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:create-contents', description: 'Creates the content item of every taxonomy entry that has none')]
final class CreateContentsCommand extends Command
{
    public function __construct(
        private readonly EntryGateway $entries,
        private readonly EntryContentWriter $writer,
        private readonly TaxonomyService $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly PermissionResolver $permissions,
        private readonly UserService $userService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only list what would be made')
            ->addOption('taxonomy', 't', InputOption::VALUE_REQUIRED, 'Only this taxonomy')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'Id of the user the contents are made by', '14');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dry = (bool) $input->getOption('dry-run');
        $only = $input->getOption('taxonomy');
        $this->permissions->setCurrentUserReference($this->userService->loadUser((int) $input->getOption('user')));

        $made = 0;
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            if (\is_string($only) && $only !== $taxonomy) {
                continue;
            }
            foreach ($this->entries->findAll($taxonomy) as $entry) {
                if ($entry->contentId !== null) {
                    continue;
                }
                $io->writeln(sprintf('%s %s/%s (#%d)', $dry ? 'would make' : 'making', $taxonomy, $entry->identifier, $entry->id));
                if (!$dry) {
                    $this->writer->createForEntry($entry, fn (int $contentId) => $this->taxonomies->linkContent($entry->id, $contentId));
                }
                ++$made;
            }
        }

        $io->success(sprintf('%d entr%s %s.', $made, $made === 1 ? 'y' : 'ies', $dry ? 'to make' : 'now with content'));

        return Command::SUCCESS;
    }
}
