<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;

/** The settings of the current siteaccess, as a map of `<namespace>.<name>` given by the test (the namespace is `masilia_taxonomy` here). */
final class ArrayConfigResolver implements ConfigResolverInterface
{
    private string $defaultNamespace = 'masilia_taxonomy';

    /** @param array<string, mixed> $parameters the settings by their full name, for example `masilia_taxonomy.taxonomies` */
    public function __construct(private readonly array $parameters = [])
    {
    }

    public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
    {
        return $this->parameters[$this->key($paramName, $namespace)];
    }

    public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
    {
        return \array_key_exists($this->key($paramName, $namespace), $this->parameters);
    }

    public function setDefaultNamespace(string $defaultNamespace): void
    {
        $this->defaultNamespace = $defaultNamespace;
    }

    public function getDefaultNamespace(): string
    {
        return $this->defaultNamespace;
    }

    private function key(string $name, ?string $namespace): string
    {
        return $namespace === null && str_starts_with($name, 'masilia_taxonomy.') ? $name : ($namespace ?? $this->defaultNamespace).'.'.$name;
    }
}
