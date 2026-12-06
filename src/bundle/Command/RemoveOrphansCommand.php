<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\UserService;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\Persistence\EntryGateway;
use Masilia\IbexaTaxonomies\Service\TaxonomyService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Finds what the entries and their contents left behind when one of the two was removed without the other: contents in the folder of a
 * taxonomy that have no entry, and entries whose content is gone. Lists them; with --delete it removes the contents and the entries.
 * The folder is read through the location tree, not the search index, so the result does not lag behind a write.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:remove-orphans', description: 'Lists (and with --delete removes) entry contents without entry and entries without content')]
final class RemoveOrphansCommand extends Command
{
    private const int PAGE = 200;

    public function __construct(
        private readonly EntryGateway $entries,
        private readonly TaxonomyService $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentService $contentService,
        private readonly LocationService $locationService,
        private readonly PermissionResolver $permissions,
        private readonly UserService $userService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('delete', null, InputOption::VALUE_NONE, 'Remove what is found (without it, only lists)')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'Id of the user that deletes', '14');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $delete = (bool) $input->getOption('delete');
        $this->permissions->setCurrentUserReference($this->userService->loadUser((int) $input->getOption('user')));

        $found = 0;
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            // Contents of the folder with no entry.
            $folder = $this->locationService->loadLocationByRemoteId($this->configuration->getParentLocationRemoteId($taxonomy));
            for ($offset = 0;; $offset += self::PAGE) {
                $children = $this->locationService->loadLocationChildren($folder, $offset, self::PAGE);
                if ($children->locations === []) {
                    break;
                }
                foreach ($children->locations as $location) {
                    if ($this->entries->findByContentId($location->contentId) !== null) {
                        continue;
                    }
                    ++$found;
                    $io->writeln(sprintf('%s: content %d "%s" has no entry', $taxonomy, $location->contentId, $location->getContentInfo()->name));
                    if ($delete) {
                        $this->contentService->deleteContent($location->getContentInfo());
                    }
                }
            }

            // Entries whose content is gone.
            foreach ($this->entries->findAll($taxonomy) as $entry) {
                if ($entry->contentId === null) {
                    continue;
                }
                try {
                    $this->contentService->loadContentInfo($entry->contentId);
                } catch (NotFoundException) {
                    ++$found;
                    $io->writeln(sprintf('%s: entry %d "%s" has no content (%d)', $taxonomy, $entry->id, $entry->identifier, $entry->contentId));
                    if ($delete) {
                        $this->taxonomies->removeForContent($entry->contentId);
                    }
                }
            }
        }

        $io->success($found === 0 ? 'Nothing is orphaned.' : sprintf('%d orphan%s %s.', $found, $found === 1 ? '' : 's', $delete ? 'removed' : 'found (run again with --delete to remove)'));

        return Command::SUCCESS;
    }
}
