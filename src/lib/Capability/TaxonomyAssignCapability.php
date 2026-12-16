<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Capability;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;

/** @internal */
final class TaxonomyAssignCapability extends AbstractCapability
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly ContentService $contentService,
        private readonly ContentTypeService $contentTypeService,
        private readonly ?TaxonomyAccess $access = null,
        private readonly ?ContentScope $contentScope = null,
    ) {
    }

    public function name(): string
    {
        return 'taxonomy.assign';
    }

    public function summary(): string
    {
        return 'Give taxonomy entries (tags, categories) to a content, through one of its taxonomy fields.';
    }

    public function description(): string
    {
        return 'Replaces the entries of the field field_identifier of the content content_id by entry_ids (taxonomy.list or taxonomy.find give '
            .'the ids; they must belong to the taxonomy of the field). A new version is published. Give an empty list to take all the entries off.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['content_id', 'field_identifier', 'entry_ids'],
            'properties' => [
                'content_id' => ['type' => 'integer'],
                'field_identifier' => ['type' => 'string', 'description' => 'A field of type taxonomy entry / entries'],
                'entry_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::WRITE;
    }

    public function requires(): array
    {
        return [['masilia_taxonomy', 'assign'], ['content', 'edit']];
    }

    public function validate(array $arguments): ?string
    {
        $info = $this->contentService->loadContentInfo((int) ($arguments['content_id'] ?? 0));
        $type = $this->contentTypeService->loadContentType($info->contentTypeId);
        $identifier = (string) ($arguments['field_identifier'] ?? '');
        $definition = $type->getFieldDefinition($identifier);
        if ($definition === null || !\in_array($definition->fieldTypeIdentifier, [AssignmentType::IDENTIFIER], true)) {
            return sprintf('"%s" is not a taxonomy field of the content type "%s".', $identifier, $type->identifier);
        }
        $taxonomy = (string) ($definition->getFieldSettings()['taxonomy'] ?? '');
        $rootId = (int) ($definition->getFieldSettings()['rootEntryId'] ?? 0);
        $entries = $this->taxonomies->loadEntries(array_values(array_map(intval(...), (array) ($arguments['entry_ids'] ?? []))));
        $sites = isset($arguments['content_id']) ? $this->contentScope?->scopesOfContent($taxonomy, $info) ?? [] : [];
        foreach ((array) ($arguments['entry_ids'] ?? []) as $id) {
            if (!isset($entries[(int) $id])) {
                return sprintf('The entry %d does not exist.', (int) $id);
            }
            if ($entries[(int) $id]->taxonomy !== $taxonomy) {
                return sprintf('The entry %d is in "%s", the field takes "%s".', (int) $id, $entries[(int) $id]->taxonomy, $taxonomy);
            }
            if (!$entries[(int) $id]->isWithin($rootId)) {
                return sprintf('The entry %d is not in the branch this field is limited to (entry %d and below).', (int) $id, $rootId);
            }
            if ($this->access !== null && !$this->access->canRead($taxonomy, $entries[(int) $id]->scope ?? TaxonomyTarget::NO_SCOPE)) {
                return sprintf('You may not read the entry %d.', (int) $id);
            }
            if ($sites !== [] && $entries[(int) $id]->scope !== null && !\in_array($entries[(int) $id]->scope, $sites, true)) {
                return sprintf('The entry %d belongs to another site (%s) than this content (%s).', (int) $id, $entries[(int) $id]->scope, implode(', ', $sites));
            }
        }

        return null;
    }

    public function preview(array $arguments): Preview
    {
        $entries = $this->taxonomies->loadEntries(array_values(array_map(intval(...), (array) ($arguments['entry_ids'] ?? []))));

        return new Preview(
            sprintf('Set %s of content %d', $arguments['field_identifier'] ?? '?', $arguments['content_id'] ?? 0),
            [['Entries', $entries === [] ? '—' : implode(', ', array_map(static fn ($e): string => $e->getName(), $entries))]],
            ['A new version is published.'],
        );
    }

    public function execute(array $arguments): CapabilityResult
    {
        $info = $this->contentService->loadContentInfo((int) $arguments['content_id']);
        $draft = $this->contentService->createContentDraft($info);
        $struct = $this->contentService->newContentUpdateStruct();
        $struct->initialLanguageCode = $info->mainLanguageCode;
        $ids = array_map(intval(...), (array) $arguments['entry_ids']);
        foreach ($draft->versionInfo->languageCodes as $language) {
            $struct->setField((string) $arguments['field_identifier'], $ids, $language);
        }
        $content = $this->contentService->publishVersion($this->contentService->updateContent($draft->versionInfo, $struct)->versionInfo);

        return CapabilityResult::ok(sprintf('%d entries given to "%s" (version %d).', \count($ids), $content->getName(), $content->versionInfo->versionNo), ['content_id' => $content->id, 'version' => $content->versionInfo->versionNo]);
    }
}
