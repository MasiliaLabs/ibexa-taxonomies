<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Service;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Throwable;

/**
 * Adds an entry to, or takes it off, several contents through a field: a new version of each content is published, as an editor would
 * do it, so the repository's own rules (permissions, validation of the field) apply. One content that fails never stops the others.
 *
 * @internal
 */
final readonly class BulkAssigner
{
    public function __construct(
        private ContentService $contentService,
        private ContentTypeService $contentTypeService,
        private ?ContentScope $contentScope = null,
    ) {
    }

    /**
     * The same, without naming the field: for each content, the fields of its type that belong to the taxonomy of the entry are tried
     * in turn, and the first that takes the entry (or, to take it off, that has it) is the one changed.
     *
     * @param list<int> $contentIds
     *
     * @return array{done: list<int>, skipped: array<int, string>}
     */
    public function applyAuto(TaxonomyEntry $entry, array $contentIds, bool $add): array
    {
        $done = [];
        $skipped = [];
        foreach (array_values(array_unique($contentIds)) as $contentId) {
            try {
                $type = $this->contentTypeService->loadContentType($this->contentService->loadContentInfo($contentId)->contentTypeId);
            } catch (Throwable $e) {
                $skipped[$contentId] = $e->getMessage();
                continue;
            }
            $fields = [];
            foreach ($type->getFieldDefinitions() as $definition) {
                if ($definition->fieldTypeIdentifier === AssignmentType::IDENTIFIER && ($definition->getFieldSettings()['taxonomy'] ?? null) === $entry->taxonomy) {
                    $fields[] = $definition->identifier;
                }
            }
            if ($fields === []) {
                $skipped[$contentId] = sprintf('This content type has no field of the taxonomy "%s".', $entry->taxonomy);
                continue;
            }

            $reasons = [];
            foreach ($fields as $field) {
                $result = $this->apply($entry, $field, [$contentId], $add);
                if ($result['done'] !== []) {
                    $done[] = $contentId;
                    continue 2;
                }
                $reasons[] = $result['skipped'][$contentId] ?? '';
            }
            $skipped[$contentId] = implode(' ', array_unique($reasons));
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    /**
     * @param list<int> $contentIds
     *
     * @return array{done: list<int>, skipped: array<int, string>}
     */
    public function apply(TaxonomyEntry $entry, string $fieldIdentifier, array $contentIds, bool $add): array
    {
        $done = [];
        $skipped = [];

        foreach (array_values(array_unique($contentIds)) as $contentId) {
            $draft = null;
            try {
                $info = $this->contentService->loadContentInfo($contentId);
                $type = $this->contentTypeService->loadContentType($info->contentTypeId);
                $definition = $type->getFieldDefinition($fieldIdentifier);
                $settings = $definition?->getFieldSettings() ?? [];
                if ($definition === null || $definition->fieldTypeIdentifier !== AssignmentType::IDENTIFIER || ($settings['taxonomy'] ?? null) !== $entry->taxonomy) {
                    $skipped[$contentId] = sprintf('"%s" is not a field of the taxonomy "%s" on this content type.', $fieldIdentifier, $entry->taxonomy);
                    continue;
                }
                if ($add && !$entry->isWithin((int) ($settings['rootEntryId'] ?? 0))) {
                    $skipped[$contentId] = 'The entry is outside the branch this field is limited to.';
                    continue;
                }

                // An entry of a site is for the contents of that site.
                if ($add && $entry->scope !== null) {
                    $sites = $this->contentScope?->scopesOfContent($entry->taxonomy, $info) ?? [];
                    if ($sites !== [] && !\in_array($entry->scope, $sites, true)) {
                        $skipped[$contentId] = 'The entry belongs to another site than this content.';
                        continue;
                    }
                }

                $current = $this->contentService->loadContent($contentId)->getFieldValue($fieldIdentifier);
                $before = $current instanceof Value ? $current->entryIds : [];
                $after = $add ? array_values(array_unique([...$before, $entry->id])) : array_values(array_diff($before, [$entry->id]));
                if ($after === $before) {
                    $skipped[$contentId] = $add ? 'The content already has the entry.' : 'The content does not have the entry.';
                    continue;
                }
                $max = (int) ($settings['maxEntries'] ?? 0);
                if ($add && $max > 0 && \count($after) > $max) {
                    $skipped[$contentId] = sprintf('The field is full (at most %d entries).', $max);
                    continue;
                }

                $draft = $this->contentService->createContentDraft($info);
                $struct = $this->contentService->newContentUpdateStruct();
                $struct->initialLanguageCode = $info->mainLanguageCode;
                // A field that is not translatable takes its value in the main language only.
                foreach ($definition->isTranslatable ? $draft->versionInfo->languageCodes : [$info->mainLanguageCode] as $language) {
                    $struct->setField($fieldIdentifier, new Value($after), $language);
                }
                $this->contentService->publishVersion($this->contentService->updateContent($draft->versionInfo, $struct)->versionInfo);
                $done[] = $contentId;
            } catch (Throwable $e) {
                // The repository refused (no permission, invalid content, no such content): say so, and go on with the next one.
                if ($draft !== null) {
                    try {
                        $this->contentService->deleteVersion($draft->versionInfo);
                    } catch (Throwable) {
                    }
                }
                $skipped[$contentId] = $e->getMessage();
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }
}
