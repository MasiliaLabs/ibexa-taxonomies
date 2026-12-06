<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Migration;

use Kaliop\IbexaMigrationBundle\API\Exception\InvalidStepDefinitionException;
use Kaliop\IbexaMigrationBundle\API\Exception\MigrationBundleException;
use Kaliop\IbexaMigrationBundle\Core\Executor\RepositoryExecutor;
use Masilia\Contracts\IbexaTaxonomies\Exception\InvalidTaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryUpdateStruct;

/**
 * The step `type: taxonomy_entry` of the Kaliop migrations (kaliop:migration:migrate): create, load, update and delete an entry of a
 * taxonomy, with references. The entry is found by `match` (id, remote_id, or taxonomy + identifier) and exactly one must match.
 *
 *   - type: taxonomy_entry
 *     mode: create
 *     taxonomy: tags
 *     identifier: energy
 *     names: { eng-GB: Energy, fre-FR: Énergie }        # main_language: the first one, unless given
 *     parent: { identifier: climate }                   # or { id: 3 }, { remote_id: … }, or parent_id: 'reference:climate_id'; leave out for the top
 *     icon: bolt
 *     color: '#F59E0B'
 *     descriptions: { eng-GB: … }
 *     image_content_id: 123
 *     remote_id: energy
 *     references:
 *       - { identifier: energy_id, attribute: id }      # then 'reference:energy_id' (e.g. rootEntryId of a field setting)
 *
 * @internal
 */
final class TaxonomyEntryExecutor extends RepositoryExecutor
{
    /** @var list<string> */
    protected $supportedStepTypes = ['taxonomy_entry'];
    /** @var list<string> */
    protected $supportedActions = ['create', 'load', 'update', 'delete'];

    public function __construct(private readonly TaxonomyServiceInterface $taxonomies)
    {
    }

    protected function create($step)
    {
        foreach (['taxonomy', 'identifier', 'names'] as $key) {
            if (!isset($step->dsl[$key])) {
                throw new InvalidStepDefinitionException("The '$key' key is missing in a taxonomy entry creation definition");
            }
        }
        $names = $this->resolveReferencesRecursively($step->dsl['names']);
        if (!\is_array($names) || $names === []) {
            throw new InvalidStepDefinitionException("'names' must give the name in at least one language, e.g. { eng-GB: Energy }");
        }
        $taxonomy = (string) $this->resolveReference($step->dsl['taxonomy']);
        $main = isset($step->dsl['main_language']) ? (string) $this->resolveReference($step->dsl['main_language']) : (string) array_key_first($names);

        try {
            $entry = $this->taxonomies->createEntry(new TaxonomyEntryCreateStruct(
                $taxonomy,
                (string) $this->resolveReference($step->dsl['identifier']),
                array_map('strval', $names),
                $main,
                $this->parentId($step, $taxonomy),
                isset($step->dsl['icon']) ? (string) $this->resolveReference($step->dsl['icon']) : null,
                isset($step->dsl['color']) ? (string) $this->resolveReference($step->dsl['color']) : null,
                isset($step->dsl['remote_id']) ? (string) $this->resolveReference($step->dsl['remote_id']) : null,
                isset($step->dsl['descriptions']) ? array_map('strval', (array) $this->resolveReferencesRecursively($step->dsl['descriptions'])) : [],
                isset($step->dsl['image_content_id']) ? (int) $this->resolveReference($step->dsl['image_content_id']) : null,
            ));
        } catch (InvalidTaxonomyEntry|TaxonomyEntryNotFound $e) {
            throw new MigrationBundleException($e->getMessage(), 0, $e);
        }

        $this->setReferences($entry, $step);

        return $entry;
    }

    protected function load($step)
    {
        $entry = $this->matchOne('load', $step);
        $this->setReferences($entry, $step);

        return $entry;
    }

    protected function update($step)
    {
        $entry = $this->matchOne('update', $step);

        try {
            $updated = $this->taxonomies->updateEntry($entry, new TaxonomyEntryUpdateStruct(
                isset($step->dsl['identifier']) ? (string) $this->resolveReference($step->dsl['identifier']) : null,
                isset($step->dsl['names']) ? array_map('strval', (array) $this->resolveReferencesRecursively($step->dsl['names'])) : null,
                isset($step->dsl['icon']) ? (string) $this->resolveReference($step->dsl['icon']) : null,
                isset($step->dsl['color']) ? (string) $this->resolveReference($step->dsl['color']) : null,
                isset($step->dsl['descriptions']) ? array_map('strval', (array) $this->resolveReferencesRecursively($step->dsl['descriptions'])) : null,
                isset($step->dsl['image_content_id']) ? (int) $this->resolveReference($step->dsl['image_content_id']) : null,
            ));
            // A move happens when the step says where the entry goes: `parent` (or parent_id), null meaning the top.
            if (\array_key_exists('parent', $step->dsl) || \array_key_exists('parent_id', $step->dsl)) {
                $parentId = $this->parentId($step, $updated->taxonomy);
                $updated = $this->taxonomies->moveEntry($updated, $parentId === null ? null : $this->taxonomies->loadEntry($parentId));
            }
        } catch (InvalidTaxonomyEntry|TaxonomyEntryNotFound $e) {
            throw new MigrationBundleException($e->getMessage(), 0, $e);
        }

        $this->setReferences($updated, $step);

        return $updated;
    }

    protected function delete($step)
    {
        $entry = $this->matchOne('delete', $step);
        $this->setReferences($entry, $step);
        $this->taxonomies->deleteEntry($entry);

        return $entry;
    }

    /** The entry a step points at: exactly one. */
    private function matchOne(string $action, $step): TaxonomyEntry
    {
        if (!isset($step->dsl['match']) || !\is_array($step->dsl['match'])) {
            throw new InvalidStepDefinitionException("A match condition is required to $action a taxonomy entry: id, remote_id, or taxonomy and identifier");
        }

        return $this->find($this->resolveReferencesRecursively($step->dsl['match']), "match of the step to $action");
    }

    /** @param array<string, mixed> $match */
    private function find(array $match, string $where, ?string $defaultTaxonomy = null): TaxonomyEntry
    {
        try {
            if (isset($match['id'])) {
                return $this->taxonomies->loadEntry((int) $match['id']);
            }
            if (isset($match['remote_id'])) {
                return $this->taxonomies->loadEntryByRemoteId((string) $match['remote_id']);
            }
            if (isset($match['identifier']) && ($match['taxonomy'] ?? $defaultTaxonomy) !== null) {
                return $this->taxonomies->loadEntryByIdentifier((string) ($match['taxonomy'] ?? $defaultTaxonomy), (string) $match['identifier']);
            }
        } catch (TaxonomyEntryNotFound $e) {
            throw new MigrationBundleException("No taxonomy entry matches the $where: ".$e->getMessage(), 0, $e);
        }

        throw new InvalidStepDefinitionException("The $where needs an id, a remote_id, or an identifier (with the taxonomy)");
    }

    /** The id of the parent a step names, or null (the top). */
    private function parentId($step, string $taxonomy): ?int
    {
        if (isset($step->dsl['parent_id'])) {
            return (int) $this->resolveReference($step->dsl['parent_id']);
        }
        if (isset($step->dsl['parent']) && \is_array($step->dsl['parent'])) {
            return $this->find($this->resolveReferencesRecursively($step->dsl['parent']), "'parent' of the step", $taxonomy)->id;
        }

        return null;
    }

    protected function getReferencesValues($object, array $referencesDefinitions, $step)
    {
        $refs = [];
        foreach ($referencesDefinitions as $key => $reference) {
            $reference = $this->parseReferenceDefinition($key, $reference);
            $refs[$reference['identifier']] = match ($reference['attribute']) {
                'id', 'entry_id' => $object->id,
                'identifier' => $object->identifier,
                'taxonomy' => $object->taxonomy,
                'remote_id' => $object->remoteId,
                'parent_id' => $object->parentId,
                'name' => $object->getName(),
                default => throw new InvalidStepDefinitionException('The taxonomy entry step does not support setting references for attribute '.$reference['attribute']),
            };
        }

        return $refs;
    }
}
