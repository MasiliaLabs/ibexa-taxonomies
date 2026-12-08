<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\DependencyInjection;

use Doctrine\DBAL\Connection;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Exception\ParameterNotFoundException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * Roots the content tree of the admin on the folders of the taxonomies.
 *
 * The content tree takes its root from `content_tree_module.contextual_tree_root_location_ids`: the outermost of those locations that
 * is an ancestor of the viewed one (without a match, the tree is rooted on the viewed location itself). The folders of the taxonomies
 * are created by migrations, so their ids differ from one environment to another and cannot be written in a configuration file:
 * this resolver adds them to that one setting, and answers nothing else (the chain goes on with the other resolvers).
 *
 * @internal
 */
final class TaxonomyTreeRoots implements ConfigResolverInterface
{
    private const string PARAMETER = 'content_tree_module.contextual_tree_root_location_ids';

    private string $defaultNamespace = 'ibexa.site_access.config';

    /** Set while the chain is asked for the configured ids, so that this resolver is skipped then */
    private bool $asking = false;

    /** @var list<int>|null */
    private ?array $folders = null;

    /** @param \Closure(): ConfigResolverInterface $chain the chain of resolvers, given late: it holds this resolver */
    public function __construct(
        private readonly \Closure $chain,
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly Connection $connection,
    ) {
    }

    public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
    {
        if ($this->asking || $paramName !== self::PARAMETER || ($namespace !== null && $namespace !== $this->defaultNamespace)) {
            throw new ParameterNotFoundException($paramName, $namespace ?? $this->defaultNamespace, [$scope ?? '']);
        }

        $this->asking = true;
        try {
            $configured = ($this->chain)()->getParameter($paramName, $namespace, $scope);
        } finally {
            $this->asking = false;
        }

        return array_values(array_unique([...(\is_array($configured) ? $configured : []), ...$this->folders()]));
    }

    public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
    {
        return false;
    }

    public function setDefaultNamespace(string $defaultNamespace): void
    {
        $this->defaultNamespace = $defaultNamespace;
    }

    public function getDefaultNamespace(): string
    {
        return $this->defaultNamespace;
    }

    /** @return list<int> the location ids of the taxonomy folders */
    private function folders(): array
    {
        if ($this->folders !== null) {
            return $this->folders;
        }

        $remoteIds = array_map(fn (string $taxonomy): string => $this->configuration->getParentLocationRemoteId($taxonomy), $this->configuration->getTaxonomies());
        if ($remoteIds === []) {
            return $this->folders = [];
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT node_id FROM ibexa_content_tree WHERE remote_id IN (?)',
            [$remoteIds],
            [\Doctrine\DBAL\ArrayParameterType::STRING],
        );

        return $this->folders = array_map('intval', $ids);
    }
}
