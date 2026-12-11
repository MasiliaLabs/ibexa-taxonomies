<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\Exception\TaxonomyEntryNotFound;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyServiceInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\FieldType\Value;
use PHPUnit\Framework\TestCase;

/** A migration names the entries of a field by identifier (the ids differ from one environment to the next). */
final class AssignmentTypeIdentifiersTest extends TestCase
{
    private function type(): AssignmentType
    {
        $ids = ['solar' => 11, 'hydrogen' => 12];
        $taxonomies = $this->createStub(TaxonomyServiceInterface::class);
        $taxonomies->method('loadEntryByIdentifier')->willReturnCallback(
            static fn (string $taxonomy, string $identifier): TaxonomyEntry => $taxonomy === 'tags' && isset($ids[$identifier])
                ? new TaxonomyEntry($ids[$identifier], $taxonomy, $identifier, ['eng-GB' => $identifier], 'eng-GB', null, 1)
                : throw new TaxonomyEntryNotFound(),
        );

        return new AssignmentType($taxonomies, ConfigurationFactory::tags());
    }

    public function testTheHashAcceptsIdentifiersWithTheirTaxonomy(): void
    {
        self::assertEquals(new Value([11, 12]), $this->type()->fromHash(['taxonomy' => 'tags', 'identifiers' => ['solar', 'hydrogen']]));
    }

    public function testTheValueIsAcceptedTheSameWay(): void
    {
        self::assertEquals(new Value([12]), $this->type()->acceptValue(['taxonomy' => 'tags', 'identifiers' => ['hydrogen']]));
    }

    public function testIdsStillWork(): void
    {
        self::assertEquals(new Value([3, 4]), $this->type()->fromHash([3, 4]));
        self::assertEquals(new Value([3]), $this->type()->fromHash(['entryIds' => [3]]));
    }

    public function testAnUnknownIdentifierIsNamedInTheError(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no entry with the identifier "nope"');
        $this->type()->fromHash(['taxonomy' => 'tags', 'identifiers' => ['solar', 'nope']]);
    }

    public function testIdentifiersWithoutATaxonomyAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"taxonomy"');
        $this->type()->fromHash(['identifiers' => ['solar']]);
    }
}
