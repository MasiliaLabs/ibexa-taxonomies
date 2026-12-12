<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Core\FieldType\ValidationError;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerType;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerValue;
use PHPUnit\Framework\TestCase;

/** The field that marks a content type as the type of the entries of a taxonomy and holds the identifier and the parent of an entry. */
final class EntryMarkerTypeTest extends TestCase
{
    private function type(): EntryMarkerType
    {
        return new EntryMarkerType(ConfigurationFactory::tags());
    }

    public function testAnEmptyValueHasNoIdentifier(): void
    {
        $type = $this->type();

        self::assertTrue($type->isEmptyValue(new EntryMarkerValue()));
        self::assertEquals(new EntryMarkerValue(), $type->getEmptyValue());
        self::assertNull($type->toHash(new EntryMarkerValue()));
        self::assertEquals(new EntryMarkerValue(), $type->fromHash(['anything']));
        self::assertEquals(new EntryMarkerValue(), $type->acceptValue(null));
        self::assertFalse($type->isEmptyValue(new EntryMarkerValue('solar')));
    }

    public function testTheHashRoundTripKeepsTheIdentifierAndTheParent(): void
    {
        $type = $this->type();
        $value = new EntryMarkerValue('solar', 42);

        self::assertSame(['identifier' => 'solar', 'parent' => 42], $type->toHash($value));
        self::assertEquals($value, $type->fromHash($type->toHash($value)));
        self::assertEquals(new EntryMarkerValue('solar'), $type->fromHash(['identifier' => ' solar ', 'parent' => 0]));
        self::assertSame('solar', (string) $value);
        self::assertSame('solar', $type->getName($value, new FieldDefinition(), 'eng-GB'));
    }

    public function testInputCanBeAnIdentifierOrAnArray(): void
    {
        $type = $this->type();

        self::assertEquals(new EntryMarkerValue('solar'), $type->acceptValue('solar'));
        self::assertEquals(new EntryMarkerValue('solar', 7), $type->acceptValue(['identifier' => 'solar', 'parent' => 7]));
    }

    public function testPersistenceKeepsTheValue(): void
    {
        $type = $this->type();
        $value = new EntryMarkerValue('solar', 42);

        $persisted = $type->toPersistenceValue($value);
        self::assertSame('solar', $persisted->sortKey);
        self::assertEquals($value, $type->fromPersistenceValue($persisted));
    }

    public function testAMalformedIdentifierIsRefused(): void
    {
        $definition = new FieldDefinition();
        self::assertSame([], $this->type()->validate($definition, new EntryMarkerValue('solar-power_2')));
        self::assertSame([], $this->type()->validate($definition, new EntryMarkerValue()));
        foreach (['Solar', 'sol ar', 'sôlar', 'a/b'] as $bad) {
            self::assertCount(1, $this->type()->validate($definition, new EntryMarkerValue($bad)), $bad);
        }
    }

    public function testThereIsOneMarkerPerTypeAndItIsSearchable(): void
    {
        self::assertTrue($this->type()->isSingular());
        self::assertTrue($this->type()->isSearchable());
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
