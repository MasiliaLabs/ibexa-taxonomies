<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\UserService;
use InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Persistence\EntryParentGateway;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Setup\ScopeSplitter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Moves a taxonomy that was global to entries per site (it needs the scopes in the configuration and their folders, made by
 * masilia:taxonomies:install; the site of a content is found through masilia/ibexa-sites). For each site it copies the entries its contents use,
 * with their parents, into the folder of the site and gives the contents the copy. The entries that were there stay until
 * --purge-legacy, which deletes the ones nothing uses any more. Take a backup of the database first.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:split-by-scope', description: 'Gives each site its own copy of the entries of a taxonomy that was global (originals stay until --purge-legacy)')]
final class SplitByScopeCommand extends Command
{
    public function __construct(
        private readonly ScopeSplitter $splitter,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentScope $contentScope,
        private readonly ContentService $contentService,
        private readonly EntryReindexer $reindexer,
        private readonly EntryParentGateway $parents,
        private readonly Repository $repository,
        private readonly PermissionResolver $permissions,
        private readonly UserService $users,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('taxonomy', InputArgument::REQUIRED, 'The taxonomy to split (it needs `scopes` in the configuration)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only say what would be copied and repointed')
            ->addOption('purge-legacy', null, InputOption::VALUE_NONE, 'Delete the entries in no site that nothing uses any more (instead of splitting)')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'The login of the user the entries are made as', 'admin');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $taxonomy = (string) $input->getArgument('taxonomy');
        $dryRun = (bool) $input->getOption('dry-run');
        if (!$this->configuration->hasTaxonomy($taxonomy) || !$this->configuration->isScoped($taxonomy)) {
            $io->error(sprintf('"%s" is not a taxonomy with scopes in the configuration.', $taxonomy));

            return Command::INVALID;
        }
        try {
            $this->permissions->setCurrentUserReference($this->users->loadUserByLogin((string) $input->getOption('user')));
        } catch (NotFoundException) {
            $io->error(sprintf('There is no user "%s".', (string) $input->getOption('user')));

            return Command::INVALID;
        }

        try {
            if ((bool) $input->getOption('purge-legacy')) {
                $result = $this->repository->sudo(fn (): array => $this->splitter->purge($taxonomy, $dryRun));
                $io->writeln(sprintf('%s entries in no site %s (with what is below them).', $dryRun ? 'Would delete' : 'Deleted', \count($result['deleted'])));
                foreach ($result['kept'] as $id => $why) {
                    $io->writeln(sprintf('  kept %d: %s', $id, $why));
                }
                $io->success($dryRun ? 'Dry run: nothing was changed.' : 'Done.');

                return Command::SUCCESS;
            }

            $result = $this->repository->sudo(fn (): array => $this->splitter->split(
                $taxonomy,
                fn (int $contentId): ?string => $this->scopeOf($taxonomy, $contentId),
                $dryRun,
                function (array $contentIds): void {
                    foreach ($contentIds as $id) {
                        $this->parents->forgetContent($id);
                    }
                    $this->reindexer->reindexContents($contentIds);
                },
            ));
        } catch (InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $rows = [];
        foreach ($result['created'] as $scope => $created) {
            $rows[] = [$scope, $created, $result['contents'][$scope], $result['repointed'][$scope]];
        }
        $io->table(['Site', $dryRun ? 'Entries to make' : 'Entries made', 'Contents', 'Assignments repointed'], $rows);
        foreach ($result['unplaced'] as $entryId => $contentIds) {
            $io->writeln(sprintf('The entry %d is also used by %d content(s) in no site (left on it): %s', $entryId, \count($contentIds), implode(', ', \array_slice($contentIds, 0, 10))));
        }
        $io->success($dryRun ? 'Dry run: nothing was changed.' : 'Done. Check with masilia:taxonomies:check, then reindex (ibexa:reindex) and delete the originals with --purge-legacy when satisfied.');

        return Command::SUCCESS;
    }

    private function scopeOf(string $taxonomy, int $contentId): ?string
    {
        try {
            return $this->contentScope->scopeOfContent($taxonomy, $this->contentService->loadContentInfo($contentId));
        } catch (NotFoundException) {
            return null;
        }
    }
}
