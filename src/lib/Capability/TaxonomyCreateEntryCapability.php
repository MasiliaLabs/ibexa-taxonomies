<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use RuntimeException;
use Throwable;

/** @internal */
final class TaxonomyCreateEntryCapability extends AbstractCapability
{
    public function __construct(
        private readonly TaxonomyServiceInterface $taxonomies,
        private readonly TaxonomyConfigurationInterface $configuration,
    ) {
    }

    public function name(): string
    {
        return 'taxonomy.create_entry';
    }

    public function summary(): string
    {
        return 'Create entries (tags, categories) in a taxonomy, several at once.';
    }

    public function description(): string
    {
        return 'Creates the entries in entries: a list of {identifier, name, language, parent_id}. identifier is lower case letters, digits, "-" '
            .'and "_", unique in the taxonomy; name is shown to editors in language (a language code such as eng-GB); parent_id is the id of '
            .'the entry it goes below (taxonomy.list gives the ids), or leave it out for the top. Two entries of the same level cannot have the '
            .'same name. Returns the ids created.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['taxonomy', 'entries'],
            'properties' => [
                'taxonomy' => ['type' => 'string'],
                'scope' => ['type' => 'string', 'description' => 'The site, of a taxonomy that has entries per site (default: the site of the parent entry, else the current one)'],
                'entries' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 100,
                    'items' => [
                        'type' => 'object',
                        'required' => ['identifier', 'name', 'language'],
                        'properties' => [
                            'identifier' => ['type' => 'string'],
                            'name' => ['type' => 'string'],
                            'language' => ['type' => 'string', 'description' => 'A language code, e.g. eng-GB'],
                            'parent_id' => ['type' => 'integer'],
                        ],
                    ],
                ],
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

    public function validate(array $arguments): ?string
    {
        $taxonomy = (string) ($arguments['taxonomy'] ?? '');
        if (!$this->configuration->hasTaxonomy($taxonomy)) {
            return sprintf('There is no taxonomy "%s". Taxonomies: %s.', $taxonomy, implode(', ', $this->configuration->getTaxonomies()));
        }

        return null;
    }

    public function preview(array $arguments): Preview
    {
        $rows = [];
        foreach ((array) ($arguments['entries'] ?? []) as $entry) {
            $rows[] = [(string) ($entry['name'] ?? '?'), (string) ($entry['identifier'] ?? '?').(isset($entry['parent_id']) ? ' (below '.$entry['parent_id'].')' : '')];
        }

        return new Preview(sprintf('Create %d entries in "%s"', \count($rows), $arguments['taxonomy'] ?? '?'), $rows);
    }

    public function execute(array $arguments): CapabilityResult
    {
        $created = [];
        $failed = [];
        foreach ((array) $arguments['entries'] as $entry) {
            try {
                $new = $this->taxonomies->createEntry(new TaxonomyEntryCreateStruct(
                    (string) $arguments['taxonomy'],
                    (string) $entry['identifier'],
                    [(string) $entry['language'] => (string) $entry['name']],
                    (string) $entry['language'],
                    isset($entry['parent_id']) ? (int) $entry['parent_id'] : null,
                    null,
                    [],
                    null,
                    isset($arguments['scope']) ? (string) $arguments['scope'] : null,
                ));
                $created[] = ['id' => $new->id, 'identifier' => $new->identifier];
            } catch (Throwable $e) {
                if (!$e instanceof InvalidTaxonomyEntry && !$e instanceof RuntimeException) {
                    throw $e;
                }
                $failed[] = sprintf('%s: %s', $entry['identifier'] ?? '?', $e->getMessage());
            }
        }

        return CapabilityResult::ok(
            sprintf('%d entries created%s.', \count($created), $failed === [] ? '' : sprintf(', %d refused', \count($failed))),
            ['created' => $created, 'refused' => $failed],
        );
    }
}
