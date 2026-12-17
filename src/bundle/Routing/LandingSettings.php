<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\Routing;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;

/**
 * The page of the entries of a taxonomy on the current siteaccess (`system.<siteaccess>.landing.<taxonomy>`): its address and how many
 * contents it lists. A siteaccess that does not say them has the ones of its group or of `default`.
 *
 * @internal
 */
final readonly class LandingSettings
{
    public const int DEFAULT_PER_PAGE = 12;

    public function __construct(private ConfigResolverInterface $configResolver)
    {
    }

    /** The address of the pages (without slashes at the ends), or null when the taxonomy has no page on this siteaccess. */
    public function prefixOf(string $taxonomy): ?string
    {
        $name = 'masilia_taxonomy.landing.'.$taxonomy.'.path_prefix';
        if (!$this->configResolver->hasParameter($name)) {
            return null;
        }
        $prefix = trim((string) $this->configResolver->getParameter($name), '/');

        return $prefix === '' ? null : $prefix;
    }

    public function perPageOf(string $taxonomy): int
    {
        $name = 'masilia_taxonomy.landing.'.$taxonomy.'.per_page';

        return $this->configResolver->hasParameter($name) ? max(1, (int) $this->configResolver->getParameter($name)) : self::DEFAULT_PER_PAGE;
    }
}
