<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyEntryAssignmentServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;

/** @internal */
final class TaxonomyListCapability extends AbstractCapability
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyEntryAssignmentServiceInterface $assignments,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly TaxonomyAccess $access,
    ) {
    }

    public function name(): string
    {
        return 'taxonomy.list';
    }

    public function summary(): string
    {
        return 'List the taxonomies (tags, categories…) and the entries of one of them, as a tree.';
    }

    public function description(): string
    {
        return 'Without arguments, lists the taxonomies with how many entries each has. With taxonomy, lists its entries in tree order: id, '
            .'identifier, name, level (1 is the top), parent id and how many contents use it. Use the ids with taxonomy.assign, '
            .'taxonomy.move_entry and taxonomy.delete_entry.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'taxonomy' => ['type' => 'string', 'description' => 'The name of a taxonomy: lists its entries'],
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

        if ($taxonomy !== '' && !$this->configuration->hasTaxonomy($taxonomy)) {
            return sprintf('There is no taxonomy "%s". Taxonomies: %s.', $taxonomy, implode(', ', $this->configuration->getTaxonomies()));
        }

        return $taxonomy !== '' && !$this->access->canRead($taxonomy) ? sprintf('You may not read the taxonomy "%s".', $taxonomy) : null;
    }

    public function execute(array $arguments): CapabilityResult
    {
        $taxonomy = (string) ($arguments['taxonomy'] ?? '');
        if ($taxonomy === '') {
            $list = [];
            foreach ($this->configuration->getTaxonomies() as $name) {
                if (!$this->access->canRead($name)) {
                    continue;
                }
                $list[] = ['taxonomy' => $name, 'label' => $this->configuration->getLabel($name), 'entries' => $this->taxonomies->countAllEntries($name)];
            }

            return CapabilityResult::ok(sprintf('%d taxonomies.', \count($list)), ['taxonomies' => $list]);
        }

        $entries = $this->taxonomies->loadAllEntries($taxonomy);
        $usages = $this->assignments->usageCounts(array_map(static fn (TaxonomyEntry $e): int => $e->id, $entries));

        return CapabilityResult::ok(sprintf('%d entries in "%s".', \count($entries), $taxonomy), [
            'taxonomy' => $taxonomy,
            'entries' => array_map(static fn (TaxonomyEntry $e): array => [
                'id' => $e->id,
                'identifier' => $e->identifier,
                'name' => $e->getName(),
                'level' => $e->level,
                'parent_id' => $e->parentId,
                'used_by' => $usages[$e->id] ?? 0,
            ], $entries),
        ]);
    }
}
