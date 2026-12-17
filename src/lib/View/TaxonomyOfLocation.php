<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\View;

use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * The taxonomy a location of the admin belongs to: the one whose folder it is, or whose entry type its content has. The admin shows the
 * taxonomy tree on these locations (instead of the content tree).
 *
 * @internal
 */
final readonly class TaxonomyOfLocation
{
    public function __construct(private TaxonomyConfigurationInterface $configuration)
    {
    }

    public function of(string $contentTypeIdentifier, ?string $locationRemoteId): ?string
    {
        $taxonomy = $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier);
        if ($taxonomy !== null || $locationRemoteId === null) {
            return $taxonomy;
        }
        foreach ($this->configuration->getTaxonomies() as $name) {
            if ($this->configuration->getParentLocationRemoteId($name) === $locationRemoteId) {
                return $name;
            }
            // The folder of one site of the taxonomy (below the folder of the taxonomy) is a page of the taxonomy too.
            foreach ($this->configuration->getScopes($name) as $scope) {
                if ($this->configuration->getScopeFolderRemoteId($name, $scope) === $locationRemoteId) {
                    return $name;
                }
            }
        }

        return null;
    }

    /** Whether the content type is the one of an entry (not the folder): the page shows an entry. */
    public function isEntryType(string $contentTypeIdentifier): bool
    {
        return $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier) !== null;
    }
}
