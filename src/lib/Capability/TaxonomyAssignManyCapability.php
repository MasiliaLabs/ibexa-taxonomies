<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;

/** @internal */
final class TaxonomyAssignManyCapability extends AbstractCapability
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
    ) {
    }

    public function name(): string
    {
        return 'taxonomy.assign_many';
    }

    public function summary(): string
    {
        return 'Give one taxonomy entry to several contents, or take it off them.';
    }

    public function description(): string
    {
        return 'Adds the entry entry_id to the field field_identifier of each content in content_ids (mode "add", the default), or takes it '
            .'off (mode "remove"), keeping the other entries of the field. A new version is published for each content that changes. '
            .'A content that cannot take the entry (wrong field, already has it, field full, no permission) is left alone and reported '
            .'with the reason. Use taxonomy.assign to replace all the entries of one content.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['entry_id', 'field_identifier', 'content_ids'],
            'properties' => [
                'entry_id' => ['type' => 'integer'],
                'field_identifier' => ['type' => 'string', 'description' => 'A taxonomy field of the contents, e.g. taxonomy_tags'],
                'content_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => ['type' => 'integer']],
                'mode' => ['type' => 'string', 'enum' => ['add', 'remove']],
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
        try {
            $this->taxonomies->loadEntry((int) ($arguments['entry_id'] ?? 0));
        } catch (TaxonomyEntryNotFound $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function preview(array $arguments): Preview
    {
        $remove = ($arguments['mode'] ?? 'add') === 'remove';
        try {
            $name = $this->taxonomies->loadEntry((int) ($arguments['entry_id'] ?? 0))->getName();
        } catch (TaxonomyEntryNotFound) {
            $name = '?';
        }

        return new Preview(
            sprintf('%s "%s" %s %d contents', $remove ? 'Take' : 'Give', $name, $remove ? 'off' : 'to', \count((array) ($arguments['content_ids'] ?? []))),
            [['Field', (string) ($arguments['field_identifier'] ?? '?')]],
            ['A new version is published for each content that changes.'],
        );
    }

    public function execute(array $arguments): CapabilityResult
    {
        $entry = $this->taxonomies->loadEntry((int) $arguments['entry_id']);
        $ids = array_values(array_map(intval(...), (array) $arguments['content_ids']));
        $result = ($arguments['mode'] ?? 'add') === 'remove'
            ? $this->assignments->unassignFromContents($entry, (string) $arguments['field_identifier'], $ids)
            : $this->assignments->assignToContents($entry, (string) $arguments['field_identifier'], $ids);

        return CapabilityResult::ok(
            sprintf('%d contents changed, %d left alone.', \count($result['done']), \count($result['skipped'])),
            ['changed' => $result['done'], 'skipped' => $result['skipped']],
        );
    }
}
