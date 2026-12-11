<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Masilia\IbexaTaxonomies\Event\NewEntryOrderSubscriber;
use Masilia\IbexaTaxonomies\Tests\Lib\Tree\InMemoryTree;
use PHPUnit\Framework\TestCase;

final class NewEntryOrderSubscriberTest extends TestCase
{
    private InMemoryTree $tree;
    private NewEntryOrderSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->tree = new InMemoryTree();
        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentType')->willReturnCallback(static fn (int $id): ContentType => new ContentType(['identifier' => $id === 7 ? 'taxonomy_entry_tags' : 'article']));
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->subscriber = new NewEntryOrderSubscriber(ConfigurationFactory::tags(), $types, $repository, $this->tree);
    }

    private function published(int $type, int $version, ?int $location = 50, int $id = 100): PublishVersionEvent
    {
        $info = new ContentInfo(['id' => $id, 'contentTypeId' => $type, 'mainLocationId' => $location]);

        $versionInfo = new VersionInfo(['versionNo' => $version, 'contentInfo' => $info]);

        return new PublishVersionEvent(new Content(['versionInfo' => $versionInfo]), $versionInfo, []);
    }

    public function testTheFirstVersionOfAnEntryTakesTheLastPlace(): void
    {
        $id = $this->tree->create('tags', 'solar', ['eng-GB' => 'Solar'], 'eng-GB', null, [], null, null);
        $this->tree->calls = [];
        $this->subscriber->onPublish($this->published(7, 1, 50, $id));

        self::assertSame(['placeLast '.$id], $this->tree->calls);
    }

    public function testNewVersionsAndOtherContentsAreLeftAlone(): void
    {
        $this->subscriber->onPublish($this->published(7, 2));
        $this->subscriber->onPublish($this->published(8, 1));
        $this->subscriber->onPublish($this->published(7, 1, null));

        self::assertSame([], $this->tree->calls);
    }
}
