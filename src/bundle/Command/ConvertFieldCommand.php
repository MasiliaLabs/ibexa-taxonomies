<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Command;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\IbexaTaxonomies\FieldType\Value as TaxonomyValue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Fills a taxonomy field from the relation list it replaces: for each published content of a type, the contents of the old field become
 * the entries (found by remote id: see masilia:taxonomies:import-from-content) of the new one. Each content gets a new published version.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:taxonomies:convert-field', description: 'Fill a taxonomy field from the relation list field it replaces')]
final class ConvertFieldCommand extends Command
{
    private const int PAGE = 100;

    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly SearchService $searchService,
        private readonly PermissionResolver $permissionResolver,
        private readonly UserService $userService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('content-type', null, InputOption::VALUE_REQUIRED, 'The content type to convert (article, event, video…)')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'The identifier of the relation list field to read')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'The identifier of the taxonomy field to fill')
            ->addOption('user-id', null, InputOption::VALUE_REQUIRED, 'The user the command acts as (it must edit the contents)', '14')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what would change, change nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $typeIdentifier = (string) $input->getOption('content-type');
        $from = (string) $input->getOption('from');
        $to = (string) $input->getOption('to');
        if ($typeIdentifier === '' || $from === '' || $to === '') {
            $io->error('--content-type, --from and --to are required.');

            return Command::INVALID;
        }
        $dryRun = (bool) $input->getOption('dry-run');

        $this->permissionResolver->setCurrentUserReference($this->userService->loadUser((int) $input->getOption('user-id')));

        $type = $this->contentTypeService->loadContentTypeByIdentifier($typeIdentifier);
        if (!$type->hasFieldDefinition($from) || !$type->hasFieldDefinition($to)) {
            $io->error(sprintf('The content type "%s" must have both the fields "%s" and "%s".', $typeIdentifier, $from, $to));

            return Command::FAILURE;
        }

        $converted = $unchanged = $missing = 0;
        $offset = 0;
        do {
            $query = new Query();
            $query->filter = new Criterion\ContentTypeIdentifier($typeIdentifier);
            $query->sortClauses = [new Query\SortClause\ContentId()];
            $query->limit = self::PAGE;
            $query->offset = $offset;
            $hits = $this->searchService->findContent($query)->searchHits;

            foreach ($hits as $hit) {
                /** @var \Ibexa\Contracts\Core\Repository\Values\Content\Content $content */
                $content = $hit->valueObject;
                $contentIds = $this->relatedContentIds($content->getFieldValue($from));

                $entryIds = [];
                foreach ($contentIds as $contentId) {
                    try {
                        $remoteId = $this->contentService->loadContentInfo($contentId)->remoteId;
                        $entryIds[] = $this->taxonomies->loadEntryByRemoteId(ImportFromContentCommand::entryRemoteId($remoteId))->id;
                    } catch (Throwable) {
                        // The content is gone, or it was not imported as an entry.
                        ++$missing;
                    }
                }

                $current = $content->getFieldValue($to);
                $already = $current instanceof TaxonomyValue ? $current->entryIds : [];
                if ($entryIds === [] || $already === $entryIds) {
                    ++$unchanged;
                    continue;
                }

                $io->writeln(sprintf('content %d "%s": %s', $content->id, $content->getName(), implode(', ', $entryIds)));
                if (!$dryRun) {
                    $draft = $this->contentService->createContentDraft($content->contentInfo);
                    $struct = $this->contentService->newContentUpdateStruct();
                    $struct->initialLanguageCode = $content->contentInfo->mainLanguageCode;
                    // A field that is not translatable takes its value in the main language only.
                    $languages = $type->getFieldDefinition($to)?->isTranslatable === true ? $content->versionInfo->languageCodes : [$content->contentInfo->mainLanguageCode];
                    foreach ($languages as $language) {
                        $struct->setField($to, $entryIds, $language);
                    }
                    $this->contentService->publishVersion($this->contentService->updateContent($draft->versionInfo, $struct)->versionInfo);
                }
                ++$converted;
            }
            $offset += self::PAGE;
        } while (\count($hits) === self::PAGE);

        $io->success(sprintf('%s%d contents converted, %d left as they are (nothing to convert or already done), %d old relations without entry.', $dryRun ? '[dry run] ' : '', $converted, $unchanged, $missing));

        return Command::SUCCESS;
    }

    /** @return list<int> the ids of the contents a relation or relation list field points to */
    private function relatedContentIds(?\Ibexa\Contracts\Core\FieldType\Value $value): array
    {
        if ($value instanceof \Ibexa\Core\FieldType\RelationList\Value) {
            return array_values(array_map(intval(...), $value->destinationContentIds));
        }
        if ($value instanceof \Ibexa\Core\FieldType\Relation\Value && $value->destinationContentId !== null) {
            return [(int) $value->destinationContentId];
        }

        return [];
    }
}
