<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\IbexaTaxonomies\Security\TaxonomyAccess;

/** @internal */
final class TaxonomyFindCapability extends AbstractCapability
{
    private const int LIMIT = 50;

    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly TaxonomyAccess $access,
    ) {
    }

    public function name(): string
    {
        return 'taxonomy.find';
    }

    public function summary(): string
    {
        return 'Find taxonomy entries (tags, categories) by a word of their name or identifier.';
    }

    public function description(): string
    {
        return 'Searches the entries of one taxonomy, or of all of them, whose name (in any language) or identifier contains the text, and '
            .'returns up to 50 with their id, identifier, name and taxonomy.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['text'],
            'properties' => [
                'text' => ['type' => 'string', 'description' => 'A word or part of a word'],
                'taxonomy' => ['type' => 'string', 'description' => 'Search only this taxonomy'],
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

    public function execute(array $arguments): CapabilityResult
    {
        $needle = mb_strtolower(trim((string) ($arguments['text'] ?? '')));
        $only = (string) ($arguments['taxonomy'] ?? '');

        $found = [];
        foreach ($only !== '' ? [$only] : $this->configuration->getTaxonomies() as $taxonomy) {
            if (!$this->configuration->hasTaxonomy($taxonomy) || !$this->access->canRead($taxonomy)) {
                continue;
            }
            foreach ($this->taxonomies->loadAllEntries($taxonomy) as $entry) {
                if (str_contains(mb_strtolower($entry->identifier.' '.implode(' ', $entry->names)), $needle)) {
                    $found[] = ['id' => $entry->id, 'taxonomy' => $taxonomy, 'identifier' => $entry->identifier, 'name' => $entry->getName()];
                }
            }
        }

        return CapabilityResult::ok(sprintf('%d entries found.', \count($found)), ['entries' => \array_slice($found, 0, self::LIMIT), 'truncated' => \count($found) > self::LIMIT]);
    }
}
