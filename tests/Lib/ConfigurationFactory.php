<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use LogicException;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Symfony\Component\Config\Definition\Processor;

/** A configuration with one taxonomy, "tags" (or the ones given), the way the bundle configuration processes it. */
final class ConfigurationFactory
{
    public static function tags(): TaxonomyConfiguration
    {
        return self::with(['tags' => 'Tags']);
    }

    /** @param array<string, string|array<string, mixed>> $taxonomies the label of each taxonomy by name (or its whole configuration) */
    public static function with(array $taxonomies): TaxonomyConfiguration
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => $taxonomies]]);

        return new TaxonomyConfiguration($processed['taxonomies'], [], new class implements SiteAccessServiceInterface {
            public function exists(string $name): bool
            {
                return false;
            }

            public function get(string $name): \Ibexa\Core\MVC\Symfony\SiteAccess
            {
                throw new LogicException('no siteaccess');
            }

            public function getAll(): iterable
            {
                return [];
            }

            public function getCurrent(): ?\Ibexa\Core\MVC\Symfony\SiteAccess
            {
                return null;
            }

            public function getSiteAccessesRelation(?\Ibexa\Core\MVC\Symfony\SiteAccess $siteAccess = null): array
            {
                return [];
            }
        }, FakeEntryTypes::conventional(array_keys($processed['taxonomies'])));
    }
}
