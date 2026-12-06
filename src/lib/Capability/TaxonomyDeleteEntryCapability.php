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
final class TaxonomyDeleteEntryCapability extends AbstractCapability
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
    ) {
    }

    public function name(): string
    {
        return 'taxonomy.delete_entry';
    }

    public function summary(): string
    {
        return 'Delete a taxonomy entry, everything below it, and take them off the contents that have them.';
    }

    public function description(): string
    {
        return 'Deletes the entry with id entry_id and all the entries below it, and removes them from the contents that have them. '
            .'This cannot be undone.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'required' => ['entry_id'], 'properties' => ['entry_id' => ['type' => 'integer']]];
    }

    public function risk(): Risk
    {
        return Risk::DESTRUCTIVE;
    }

    public function requires(): array
    {
        return [['masilia_taxonomy', 'manage']];
    }

    public function preview(array $arguments): Preview
    {
        try {
            $entry = $this->taxonomies->loadEntry((int) ($arguments['entry_id'] ?? 0));
        } catch (TaxonomyEntryNotFound) {
            return new Preview('Delete a taxonomy entry');
        }
        $below = \count($this->taxonomies->loadDescendants($entry));

        return new Preview(
            sprintf('Delete "%s"', $entry->getName()),
            [['Entries deleted', (string) ($below + 1)], ['Contents that have it', (string) $this->assignments->countUsages($entry)]],
            ['This cannot be undone.'],
        );
    }

    public function execute(array $arguments): CapabilityResult
    {
        try {
            $deleted = $this->taxonomies->deleteEntry($this->taxonomies->loadEntry((int) $arguments['entry_id']));
        } catch (TaxonomyEntryNotFound $e) {
            return CapabilityResult::error($e->getMessage());
        }

        return CapabilityResult::ok(sprintf('%d entries deleted.', $deleted), ['deleted' => $deleted]);
    }
}
