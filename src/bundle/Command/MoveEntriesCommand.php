<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use ArrayObject;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\UserService;
use InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\Persistence\EntryParentGateway;
use Masilia\IbexaTaxonomies\Search\EntryReindexer;
use Masilia\IbexaTaxonomies\Setup\EntryMover;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Moves entries from one taxonomy to another (an entry that sits in the wrong vocabulary), from a YAML map:
 *
 *   - { from: tags:summit, to: formats, scope: mattcch_group }                  # a copy in "formats", the contents follow, the original goes
 *   - { from: categories:policy, into: topics:policy, scope: mattcch_group }    # the contents go to the entry "policy" of "topics" (a merge)
 *
 * `scope` is optional: without it every site of the taxonomy is looked at. A content takes the entry in the field of the target taxonomy of its
 * type (the same version and language). Run it again and what was moved is not found. Take a backup of the database first.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:move-entries', description: 'Moves entries to another taxonomy, from a YAML map (the contents follow)')]
final class MoveEntriesCommand extends Command
{
    public function __construct(
        private readonly EntryMover $mover,
        private readonly EntryReader $entries,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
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
            ->addArgument('map', InputArgument::REQUIRED, 'The YAML file: a list of { from: <taxonomy>:<identifier>, to: <taxonomy> | into: <taxonomy>:<identifier>, scope: <site> }')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only say what would be moved')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'The login of the user the entries are made as', 'admin');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $file = (string) $input->getArgument('map');
        try {
            $map = Yaml::parseFile($file);
            if (!\is_array($map)) {
                throw new InvalidArgumentException('The map must be a list.');
            }
            $this->permissions->setCurrentUserReference($this->users->loadUserByLogin((string) $input->getOption('user')));
        } catch (ParseException|InvalidArgumentException|NotFoundException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        /** @var ArrayObject<int, array{string, string, string, int, int}> $rows the lines done so far, also when a later one fails */
        $rows = new ArrayObject();
        try {
            $this->repository->sudo(function () use ($map, $dryRun, $rows): void {
                foreach ($map as $line) {
                    foreach ($this->line((array) $line, $dryRun) as $row) {
                        $rows->append($row);
                    }
                }
            });
        } catch (InvalidArgumentException $e) {
            $io->error($e->getMessage());
            if (\count($rows) > 0) {
                $io->table(['Entry', 'Site', 'To', 'Assignments', 'Dropped'], $rows->getArrayCopy());
            }

            return Command::INVALID;
        }

        $io->table(['Entry', 'Site', 'To', 'Assignments', 'Dropped'], $rows->getArrayCopy());
        $io->success($dryRun ? 'Dry run: nothing was changed.' : 'Done. Check with masilia:taxonomies:check and reindex (ibexa:reindex).');

        return Command::SUCCESS;
    }

    /**
     * @param array<mixed> $line
     *
     * @return list<array{string, string, string, int, int}>
     */
    private function line(array $line, bool $dryRun): array
    {
        [$from, $identifier] = $this->pair((string) ($line['from'] ?? ''), 'from');
        $into = isset($line['into']) ? $this->pair((string) $line['into'], 'into') : null;
        $target = $into[0] ?? (string) ($line['to'] ?? '');
        if (!$this->configuration->hasTaxonomy($from) || !$this->configuration->hasTaxonomy($target)) {
            throw new InvalidArgumentException(sprintf('Unknown taxonomy in "%s" -> "%s".', $from, $target));
        }
        $scopes = isset($line['scope']) ? [(string) $line['scope']] : ($this->configuration->isScoped($from) ? $this->configuration->getScopes($from) : [null]);

        $out = [];
        foreach ($scopes as $scope) {
            $source = $this->entries->findInScope($from, $identifier, $scope);
            if ($source === null) {
                continue;
            }
            $result = $this->mover->move(
                $source,
                $target,
                $into[1] ?? null,
                fn (int $contentId): ?int => $this->definitionOf($contentId, $target),
                $dryRun,
                function (array $contentIds): void {
                    foreach ($contentIds as $id) {
                        $this->parents->forgetContent($id);
                    }
                    $this->reindexer->reindexContents($contentIds);
                },
            );
            $out[] = [$from.':'.$identifier, $scope ?? '-', $into !== null ? $into[0].':'.$into[1] : $target, $result['rows'], $result['dropped']];
        }

        return $out;
    }

    /** @return array{string, string} */
    private function pair(string $value, string $key): array
    {
        $parts = explode(':', $value, 2);
        if (\count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new InvalidArgumentException(sprintf('"%s" must be <taxonomy>:<identifier>, got "%s".', $key, $value));
        }

        return [$parts[0], $parts[1]];
    }

    /** The id of the field that holds the entries of the taxonomy on the type of a content. */
    private function definitionOf(int $contentId, string $taxonomy): ?int
    {
        try {
            $type = $this->contentTypeService->loadContentType($this->contentService->loadContentInfo($contentId)->contentTypeId);
        } catch (NotFoundException) {
            return null;
        }
        foreach ($type->getFieldDefinitionsOfType(AssignmentType::IDENTIFIER) as $definition) {
            if (($definition->getFieldSettings()['taxonomy'] ?? '') === $taxonomy) {
                return $definition->id;
            }
        }

        return null;
    }
}
