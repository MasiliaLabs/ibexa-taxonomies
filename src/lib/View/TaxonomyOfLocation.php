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
final class TaxonomyOfLocation
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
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
        }

        return null;
    }

    /** Whether the content type is the one of an entry (not the folder): the page shows an entry. */
    public function isEntryType(string $contentTypeIdentifier): bool
    {
        return $this->configuration->getTaxonomyOfContentType($contentTypeIdentifier) !== null;
    }
}
