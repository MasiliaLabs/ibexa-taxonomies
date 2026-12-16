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
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => ['label' => 'Tags', 'scopes' => ['site_a_group', 'site_b_group']], 'categories' => 'Categories']]]);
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

    public function testAValueWithASiteCoversOnlyTheEntriesOfThatSite(): void
    {
        $limitation = $this->type->buildValue(['tags:site_a_group']);
        $user = $this->createStub(UserReference::class);
        $entry = static fn (?string $scope): TaxonomyEntryCreateStruct => new TaxonomyEntryCreateStruct('tags', 'x', ['eng-GB' => 'X'], 'eng-GB', null, null, [], null, $scope);

        self::assertSame(Type::ACCESS_GRANTED, $this->type->evaluate($limitation, $user, $entry('site_a_group')));
        self::assertSame(Type::ACCESS_DENIED, $this->type->evaluate($limitation, $user, $entry('site_b_group')));
        self::assertSame(Type::ACCESS_DENIED, $this->type->evaluate($limitation, $user, $entry(null)), 'an entry of no site is not the site\'s');
        self::assertSame(Type::ACCESS_GRANTED, $this->type->evaluate($limitation, $user, new TaxonomyTarget('tags', 'site_a_group')));
        self::assertSame(Type::ACCESS_DENIED, $this->type->evaluate($limitation, $user, new TaxonomyTarget('tags', 'site_b_group')));
        self::assertSame(Type::ACCESS_GRANTED, $this->type->evaluate($limitation, $user, new TaxonomyTarget('tags')), 'the taxonomy as a whole is seen by a role of one of its sites');
        self::assertSame(Type::ACCESS_DENIED, $this->type->evaluate($limitation, $user, new TaxonomyTarget('categories')));
    }

    public function testAValueWithoutASiteCoversEverySite(): void
    {
        $limitation = $this->type->buildValue(['tags']);

        self::assertSame(Type::ACCESS_GRANTED, $this->type->evaluate($limitation, $this->createStub(UserReference::class), new TaxonomyTarget('tags', 'site_b_group')));
    }

    public function testASiteMustBeOneOfTheTaxonomy(): void
    {
        self::assertSame([], $this->type->validate(new TaxonomyLimitation(['limitationValues' => ['tags:site_a_group', 'tags']])));
        self::assertCount(1, $this->type->validate(new TaxonomyLimitation(['limitationValues' => ['tags:regain_group']])));
        self::assertCount(1, $this->type->validate(new TaxonomyLimitation(['limitationValues' => ['categories:site_a_group']])));
        self::assertArrayHasKey('tags:site_b_group', $this->type->valueSchema());
        self::assertArrayNotHasKey('categories:site_b_group', $this->type->valueSchema());
    }
}
