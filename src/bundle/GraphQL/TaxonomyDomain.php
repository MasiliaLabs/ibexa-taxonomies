<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\GraphQL;

use Generator;
use Ibexa\GraphQL\Schema\Builder;
use Ibexa\GraphQL\Schema\Builder\Input;
use Ibexa\GraphQL\Schema\Domain\Iterator;
use Ibexa\GraphQL\Schema\Worker;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * One field per taxonomy on the `Domain` type of the schema (`tags`, `categories`...), of the type `MasiliaTaxonomy`:
 *
 *     { content { ... } tags { entry(identifier: "solar") { name children { name } } entries(limit: 20) { name } } }
 *
 * It is both the iterator (one item per configured taxonomy) and the worker that adds the field, like the image variations of Ibexa.
 * A taxonomy whose name is not a valid GraphQL name, or that clashes with a field of the domain, is left out.
 *
 * @internal
 */
final readonly class TaxonomyDomain implements Iterator, Worker
{
    public const string ARGUMENT = 'MasiliaTaxonomy';

    public function __construct(private TaxonomyConfigurationInterface $configuration)
    {
    }

    public function init(Builder $schema): void
    {
        // The `Domain` type is made by the content iterator of Ibexa; the type of the field is in MasiliaTaxonomy.types.yaml.
    }

    /** @return Generator<int, array{MasiliaTaxonomy: array{name: string}}> */
    public function iterate(): Generator
    {
        foreach ($this->configuration->getTaxonomies() as $taxonomy) {
            yield [self::ARGUMENT => ['name' => $taxonomy]];
        }
    }

    /** @param array<mixed> $args */
    public function work(Builder $schema, array $args): void
    {
        /** @var array{name: string} $taxonomy */
        $taxonomy = $args[self::ARGUMENT];
        $name = $taxonomy['name'];
        $schema->addFieldToType('Domain', new Input\Field($name, 'MasiliaTaxonomy', [
            'description' => $this->configuration->getLabel($name),
            'resolve' => sprintf('@=query("MasiliaTaxonomy", "%s")', $name),
        ]));
    }

    /** @param array<mixed> $args */
    public function canWork(Builder $schema, array $args): bool
    {
        $name = $args[self::ARGUMENT]['name'] ?? null;

        return \is_string($name)
            && preg_match('/^[_A-Za-z][_0-9A-Za-z]*$/', $name) === 1
            && !$schema->hasTypeWithField('Domain', $name);
    }
}
