<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;

/** @internal */
final class TaxonomyMoveEntryCapability extends AbstractCapability
{
    public function __construct(private readonly TaxonomyServiceInterface $taxonomies)
    {
    }

    public function name(): string
    {
        return 'taxonomy.move_entry';
    }

    public function summary(): string
    {
        return 'Move a taxonomy entry (with what is below it) under another entry, or to the top.';
    }

    public function description(): string
    {
        return 'Moves the entry with id entry_id under the entry parent_id of the same taxonomy, or to the top when parent_id is left out. '
            .'An entry cannot move into itself or below itself. The contents that have the entry keep it.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['entry_id'],
            'properties' => [
                'entry_id' => ['type' => 'integer'],
                'parent_id' => ['type' => 'integer', 'description' => 'The new parent; leave out for the top'],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::WRITE;
    }

    public function requires(): array
    {
        return [['masilia_taxonomy', 'manage']];
    }

    public function execute(array $arguments): CapabilityResult
    {
        try {
            $entry = $this->taxonomies->loadEntry((int) $arguments['entry_id']);
            $parent = isset($arguments['parent_id']) ? $this->taxonomies->loadEntry((int) $arguments['parent_id']) : null;
            $moved = $this->taxonomies->moveEntry($entry, $parent);
        } catch (TaxonomyEntryNotFound|InvalidTaxonomyEntry $e) {
            return CapabilityResult::error($e->getMessage());
        }

        return CapabilityResult::ok(sprintf('"%s" moved%s.', $moved->getName(), $parent === null ? ' to the top' : ' below "'.$parent->getName().'"'), ['id' => $moved->id, 'level' => $moved->level]);
    }
}
