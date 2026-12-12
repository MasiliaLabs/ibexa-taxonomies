<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Tests\Lib\FakeEntryTypes;
use Masilia\IbexaTaxonomies\Tree\EntryFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class EntryFactoryTest extends TestCase
{
    private EntryFactory $factory;

    protected function setUp(): void
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => 'Tags']]]);
        $this->factory = new EntryFactory(new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), FakeEntryTypes::conventional(array_keys($processed['taxonomies']))));
    }

    public function testTheContentGivesTheEntry(): void
    {
        $content = ContentFixtures::content(
            42,
            ' resilience ',
            ['eng-GB' => 'Resilience', 'fre-FR' => 'Résilience'],
            ['description' => ['eng-GB' => 'About it', 'fre-FR' => '']],
            remoteId: 'abc',
        );

        $entry = $this->factory->create($content, 'tags', [10, 20]);

        self::assertNotNull($entry);
        self::assertSame(42, $entry->id);
        self::assertSame(42, $entry->id);
        self::assertSame('resilience', $entry->identifier);
        self::assertSame('tags', $entry->taxonomy);
        self::assertSame(['eng-GB' => 'Resilience', 'fre-FR' => 'Résilience'], $entry->names);
        self::assertSame('eng-GB', $entry->mainLanguageCode);
        self::assertSame(20, $entry->parentId);
        self::assertSame(3, $entry->level);
        self::assertSame([10, 20], $entry->path);
        self::assertSame(['eng-GB' => 'About it'], $entry->descriptions);
        self::assertSame('abc', $entry->remoteId);
    }

    public function testARootHasNoParentAndLevelOne(): void
    {
        $entry = $this->factory->create(ContentFixtures::content(1, 'solar', ['eng-GB' => 'Solar']), 'tags', []);

        self::assertNotNull($entry);
        self::assertNull($entry->parentId);
        self::assertSame(1, $entry->level);
    }

    public function testAContentWithoutIdentifierIsNoEntry(): void
    {
        self::assertNull($this->factory->create(ContentFixtures::content(1, '  ', ['eng-GB' => 'Nameless']), 'tags', []));
    }
}
