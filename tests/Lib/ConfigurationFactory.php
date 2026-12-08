<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Symfony\Component\Config\Definition\Processor;

/** A configuration with one taxonomy, "tags", the way the bundle configuration processes it. */
final class ConfigurationFactory
{
    public static function tags(): TaxonomyConfiguration
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => 'Tags']]]);

        return new TaxonomyConfiguration($processed['taxonomies'], [], new class implements SiteAccessServiceInterface {
            public function exists(string $name): bool
            {
                return false;
            }

            public function get(string $name): \Ibexa\Core\MVC\Symfony\SiteAccess
            {
                throw new \LogicException('no siteaccess');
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
        });
    }
}
