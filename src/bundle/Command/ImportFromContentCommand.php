<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationQuery;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Makes taxonomy entries of the tag / category contents of a folder: the hierarchy is the one of their locations, the names are those of
 * every translation, the icon and the colour are kept, and the remote id of the content becomes the remote id of the entry (that is how
 * masilia:taxonomies:convert-field finds the entry of an old relation). Run again, it creates only what is missing.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:import-from-content', description: 'Create taxonomy entries from the tag / category contents under a folder')]
final class ImportFromContentCommand extends Command
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly ContentService $contentService,
        private readonly LocationService $locationService,
        private readonly SearchService $searchService,
        private readonly PermissionResolver $permissionResolver,
        private readonly UserService $userService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('taxonomy', null, InputOption::VALUE_REQUIRED, 'The taxonomy that receives the entries (tags, categories…)')
            ->addOption('content-type', null, InputOption::VALUE_REQUIRED, 'The content type of the entries to read (tag, category…)')
            ->addOption('root-remote-id', null, InputOption::VALUE_REQUIRED, 'The remote id of the folder content that holds them (<site>_tags_folder…)')
            ->addOption('name-field', null, InputOption::VALUE_REQUIRED, 'The field that holds the name', 'name')
            ->addOption('identifier-field', null, InputOption::VALUE_REQUIRED, 'The field that holds the identifier', 'identifier')
            ->addOption('user-id', null, InputOption::VALUE_REQUIRED, 'The user the command acts as (it must read the contents)', '14')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be created, change nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $taxonomy = (string) $input->getOption('taxonomy');
        $type = (string) $input->getOption('content-type');
        $rootRemoteId = (string) $input->getOption('root-remote-id');
        if ($taxonomy === '' || $type === '' || $rootRemoteId === '') {
            $io->error('--taxonomy, --content-type and --root-remote-id are required.');

            return Command::INVALID;
        }
        $dryRun = (bool) $input->getOption('dry-run');
        $nameField = (string) $input->getOption('name-field');
        $identifierField = (string) $input->getOption('identifier-field');

        $this->permissionResolver->setCurrentUserReference($this->userService->loadUser((int) $input->getOption('user-id')));

        try {
            $root = $this->locationService->loadLocation((int) $this->contentService->loadContentInfoByRemoteId($rootRemoteId)->mainLocationId);
        } catch (NotFoundException) {
            $io->error(sprintf('No content has the remote id "%s".', $rootRemoteId));

            return Command::FAILURE;
        }

        $query = new LocationQuery();
        $query->filter = new Criterion\LogicalAnd([new Criterion\Subtree($root->pathString), new Criterion\ContentTypeIdentifier($type), new Criterion\Location\Depth(Criterion\Operator::GT, $root->depth)]);
        $query->sortClauses = [new SortClause\Location\Path()];
        $query->limit = 10000;

        /** @var array<int, int> $entryByLocation the entry made for a location */
        $entryByLocation = [];
        $created = $existing = $failed = 0;

        foreach ($this->searchService->findLocations($query)->searchHits as $hit) {
            /** @var \Ibexa\Contracts\Core\Repository\Values\Content\Location $location */
            $location = $hit->valueObject;
            $content = $this->contentService->loadContent($location->contentId);
            $remoteId = $content->contentInfo->remoteId;
            $parentId = $entryByLocation[$location->parentLocationId] ?? null;

            try {
                $entry = $this->taxonomies->loadEntryByRemoteId($remoteId);
                $entryByLocation[$location->id] = $entry->id;
                ++$existing;
                continue;
            } catch (TaxonomyEntryNotFound) {
            }

            [$names, $main] = $this->names($content, $nameField);
            $identifier = $this->identifier($content, $identifierField, $names[$main] ?? (string) $content->id, $taxonomy);
            if ($names === []) {
                $io->warning(sprintf('Content %d has no name: skipped.', $content->id));
                ++$failed;
                continue;
            }

            $icon = $this->text($content, 'icon');
            $color = $this->text($content, 'color');
            [$descriptions] = $this->names($content, 'description');
            $imageValue = $content->getFieldValue('image');
            $imageContentId = $imageValue instanceof \Ibexa\Core\FieldType\ImageAsset\Value && $imageValue->destinationContentId !== null ? (int) $imageValue->destinationContentId : null;
            $io->writeln(sprintf('%s%s <comment>%s</comment> (content %d)', str_repeat('  ', $location->depth - $root->depth - 1), $names[$main] ?? '', $identifier, $content->id));

            if ($dryRun) {
                ++$created;
                continue;
            }

            try {
                $entry = $this->taxonomies->createEntry(new TaxonomyEntryCreateStruct($taxonomy, $identifier, $names, $main, $parentId, $icon, $color, $remoteId, $descriptions, $imageContentId));
                $entryByLocation[$location->id] = $entry->id;
                ++$created;
            } catch (InvalidTaxonomyEntry $e) {
                $io->warning(sprintf('Content %d "%s": %s', $content->id, $names[$main], $e->getMessage()));
                ++$failed;
            }
        }

        $io->success(sprintf('%s%d entries created, %d already there, %d skipped.', $dryRun ? '[dry run] ' : '', $created, $existing, $failed));

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /** @return array{0: array<string, string>, 1: string} the names by language, and the main language */
    private function names(Content $content, string $field): array
    {
        $names = [];
        foreach ($content->versionInfo->languageCodes as $language) {
            $value = $content->getFieldValue($field, $language);
            $text = $value === null ? '' : trim((string) $value);
            if ($text !== '') {
                $names[$language] = $text;
            }
        }
        $main = $content->contentInfo->mainLanguageCode;
        if (!isset($names[$main]) && $names !== []) {
            $main = array_key_first($names);
        }

        return [$names, $main];
    }

    private function identifier(Content $content, string $field, string $fallbackName, string $taxonomy): string
    {
        $value = $content->getFieldValue($field);
        $text = $value === null ? '' : trim((string) $value);
        if ($text === '') {
            $text = $fallbackName;
        }
        $slug = trim((string) preg_replace('/[^a-z0-9_\-]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', $text))), '-');
        $slug = $slug === '' ? 'entry-'.$content->id : $slug;

        // An identifier is unique in a taxonomy: when a copy is already there (another folder, same word), the content id makes it different.
        try {
            $this->taxonomies->loadEntryByIdentifier($taxonomy, $slug);

            return $slug.'-'.$content->id;
        } catch (TaxonomyEntryNotFound) {
            return $slug;
        }
    }

    private function text(Content $content, string $field): ?string
    {
        $value = $content->getFieldValue($field);
        $text = $value === null ? '' : trim((string) $value);

        return $text === '' ? null : $text;
    }
}
