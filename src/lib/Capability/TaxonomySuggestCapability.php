<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Capability;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\Contracts\IbexaAi\Content\FieldTexts;
use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Suggestion\EntrySuggester;
use Masilia\IbexaTaxonomies\Suggestion\SuggestionUnavailable;

/** @internal */
final class TaxonomySuggestCapability extends AbstractCapability
{
    public function __construct(
        private readonly EntrySuggester $suggester,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
        private readonly TaxonomyAccess $access,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly FieldTexts $fieldTexts,
        private readonly ConfigResolverInterface $configResolver,
        private readonly ?ContentScope $contentScope = null,
    ) {
    }

    public function name(): string
    {
        return 'taxonomy.suggest';
    }

    public function summary(): string
    {
        return 'Suggest the tags or categories (taxonomy entries) that fit a text or a content best.';
    }

    public function description(): string
    {
        return 'Compares the meaning of a text, or of the text fields of a content, with the entries of one taxonomy and returns the nearest '
            .'ones (3 by default), best first, without the entries the content already has. Reads only: use taxonomy.assign to give one. '
            .'Needs the semantic search of the project (embeddings) to be set up.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['taxonomy'],
            'properties' => [
                'taxonomy' => ['type' => 'string', 'description' => 'The taxonomy, for example tags'],
                'content_id' => ['type' => 'integer', 'description' => 'The content to suggest for: its text fields are read'],
                'text' => ['type' => 'string', 'description' => 'The text to suggest for, instead of a content'],
                'limit' => ['type' => 'integer', 'description' => 'How many entries at most (default 3, 20 at most)'],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_taxonomy', 'read']];
    }

    public function validate(array $arguments): ?string
    {
        $taxonomy = (string) ($arguments['taxonomy'] ?? '');
        if (!$this->configuration->hasTaxonomy($taxonomy) || !$this->access->canRead($taxonomy)) {
            return sprintf('The taxonomy "%s" does not exist or is not readable.', $taxonomy);
        }
        if (trim((string) ($arguments['text'] ?? '')) === '' && (int) ($arguments['content_id'] ?? 0) <= 0) {
            return 'Give a content_id or a text.';
        }

        return null;
    }

    public function execute(array $arguments): CapabilityResult
    {
        $taxonomy = (string) $arguments['taxonomy'];
        $text = trim((string) ($arguments['text'] ?? ''));
        $exclude = [];
        $scope = null;
        $contentId = (int) ($arguments['content_id'] ?? 0);
        if ($contentId > 0) {
            $content = $this->contentService->loadContent($contentId);
            $text = trim($text."\n".$this->textOf($content));
            // The suggestions are the entries of the site of the content.
            $scope = $this->contentScope?->scopeOfContent($taxonomy, $content->contentInfo);
            foreach ($this->assignments->loadAssignments($contentId, $content->versionInfo->versionNo) as $assignment) {
                $exclude[] = $assignment->entryId;
            }
        }

        try {
            $entries = $this->suggester->suggest($taxonomy, $text, $exclude, 0, isset($arguments['limit']) ? (int) $arguments['limit'] : null, $scope);
        } catch (SuggestionUnavailable $e) {
            return CapabilityResult::error($e->getMessage());
        }

        $list = array_map(static fn ($entry): array => ['id' => $entry->id, 'identifier' => $entry->identifier, 'name' => $entry->getName()], $entries);

        return CapabilityResult::ok(sprintf('%d entries suggested.', \count($list)), ['entries' => $list]);
    }

    private function textOf(Content $content): string
    {
        $types = (array) $this->configResolver->getParameter('masilia_taxonomy.suggestions.field_types');
        $type = $this->contentTypeService->loadContentType($content->contentInfo->contentTypeId);
        $texts = [];
        foreach ($type->getFieldDefinitions() as $definition) {
            $field = $content->getField($definition->identifier);
            if ($field === null || !\in_array($definition->fieldTypeIdentifier, $types, true)) {
                continue;
            }
            $value = trim($this->fieldTexts->toString($field, $definition));
            if ($value !== '') {
                $texts[] = $value;
            }
        }

        return implode("\n", $texts);
    }
}
