<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\FieldType\ValidationError;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerType;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;
use PHPUnit\Framework\TestCase;

/** The field that marks a content type as the type of the entries of a taxonomy: no data, one setting, one per type. */
final class EntryMarkerTypeTest extends TestCase
{
    private function type(): EntryMarkerType
    {
        return new EntryMarkerType(ConfigurationFactory::tags());
    }

    public function testTheFieldHoldsNoData(): void
    {
        $type = $this->type();

        self::assertTrue($type->isEmptyValue(new EntryMarkerValue()));
        self::assertEquals(new EntryMarkerValue(), $type->getEmptyValue());
        self::assertNull($type->toHash(new EntryMarkerValue()));
        self::assertEquals(new EntryMarkerValue(), $type->fromHash(['anything']));
        self::assertEquals(new EntryMarkerValue(), $type->acceptValue(null));
        self::assertSame('', (string) new EntryMarkerValue());
    }

    public function testThereIsOneMarkerPerTypeAndItIsNotSearchable(): void
    {
        self::assertTrue($this->type()->isSingular());
        self::assertFalse($this->type()->isSearchable());
        self::assertFalse($this->type()->onlyEmptyInstance());
        self::assertSame('masilia_taxonomy_entry', $this->type()->getFieldTypeIdentifier());
    }

    public function testTheSettingIsAConfiguredTaxonomy(): void
    {
        self::assertSame([], $this->type()->validateFieldSettings(['taxonomy' => 'tags']));
        self::assertContainsOnlyInstancesOf(ValidationError::class, $this->type()->validateFieldSettings(['taxonomy' => 'nope']));
        self::assertCount(1, $this->type()->validateFieldSettings(['taxonomy' => 'nope']));
        self::assertCount(1, $this->type()->validateFieldSettings(['taxonomy' => '']));
        self::assertCount(1, $this->type()->validateFieldSettings(['taxonomy' => 3]));
        self::assertCount(1, $this->type()->validateFieldSettings(['other' => 'x']));
    }

    public function testANewFieldStartsWithTheFirstTaxonomy(): void
    {
        self::assertSame('tags', $this->type()->getSettingsSchema()['taxonomy']['default']);
    }

    public function testItsOwnValueIsAccepted(): void
    {
        $type = new EntryMarkerType(ConfigurationFactory::tags());

        self::assertInstanceOf(EntryMarkerValue::class, $type->acceptValue(new EntryMarkerValue()));
        self::assertInstanceOf(EntryMarkerValue::class, $type->acceptValue(null));
    }
}
