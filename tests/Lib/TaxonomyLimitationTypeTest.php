<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Limitation\Type;
use Ibexa\Contracts\Core\Repository\Values\User\UserReference;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryCreateStruct;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Security\Limitation\TaxonomyLimitation;
use Masilia\IbexaTaxonomies\Security\Limitation\TaxonomyLimitationType;
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\Processor;

final class TaxonomyLimitationTypeTest extends TestCase
{
    private TaxonomyLimitationType $type;

    protected function setUp(): void
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => 'Tags', 'categories' => 'Categories']]]);
        $this->type = new TaxonomyLimitationType(new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies']))));
    }

    public function testATargetEntryOrCreateStructIsJudgedByItsTaxonomy(): void
    {
        $limitation = $this->type->buildValue(['tags']);
        $user = $this->createStub(UserReference::class);

        self::assertSame(Type::ACCESS_GRANTED, $this->type->evaluate($limitation, $user, new TaxonomyTarget('tags')));
        self::assertSame(Type::ACCESS_DENIED, $this->type->evaluate($limitation, $user, new TaxonomyTarget('categories')));
        self::assertSame(Type::ACCESS_GRANTED, $this->type->evaluate($limitation, $user, new TaxonomyEntryCreateStruct('tags', 'x', ['eng-GB' => 'X'], 'eng-GB')));
        self::assertSame(Type::ACCESS_DENIED, $this->type->evaluate($limitation, $user, new TaxonomyEntryCreateStruct('categories', 'x', ['eng-GB' => 'X'], 'eng-GB')));
    }

    public function testAnObjectWithoutTaxonomyIsNotJudged(): void
    {
        self::assertSame(Type::ACCESS_ABSTAIN, $this->type->evaluate($this->type->buildValue(['tags']), $this->createStub(UserReference::class), new stdClass()));
    }

    public function testOnlyConfiguredTaxonomiesAreValid(): void
    {
        self::assertSame([], $this->type->validate(new TaxonomyLimitation(['limitationValues' => ['tags', 'categories']])));
        self::assertCount(1, $this->type->validate(new TaxonomyLimitation(['limitationValues' => ['tags', 'nope']])));
    }
}
