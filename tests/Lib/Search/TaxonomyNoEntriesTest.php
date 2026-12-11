<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Search;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyEntryId;
use Masilia\Contracts\IbexaTaxonomies\Search\Criterion\TaxonomyNoEntries;
use Masilia\IbexaTaxonomies\Search\Legacy\TaxonomyCriterionHandler;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use PHPUnit\Framework\TestCase;

final class TaxonomyNoEntriesTest extends TestCase
{
    public function testTheCriterionNamesTheFieldOrNone(): void
    {
        self::assertNull((new TaxonomyNoEntries())->target);
        self::assertSame('taxonomy_tags', (new TaxonomyNoEntries('taxonomy_tags'))->target);
        self::assertTrue((new TaxonomyNoEntries())->value[0]);
    }

    private function handler(): TaxonomyCriterionHandler
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('createQueryBuilder')->willReturnCallback(fn (): QueryBuilder => new QueryBuilder($this->createConfiguredStub(Connection::class, ['getDatabasePlatform' => new MySQLPlatform()])));

        return new TaxonomyCriterionHandler($connection, $this->createStub(EntryReader::class));
    }

    public function testTheLegacyHandlerTakesBothCriteria(): void
    {
        $handler = $this->handler();

        self::assertTrue($handler->accept(new TaxonomyNoEntries()));
        self::assertTrue($handler->accept(new TaxonomyEntryId(3)));
    }
}
