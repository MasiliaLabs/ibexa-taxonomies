<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\AdminUi\Tab\Event\TabGroupEvent;
use Ibexa\AdminUi\Tab\TabGroup;
use Ibexa\Contracts\AdminUi\Tab\TabInterface;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Masilia\Bundle\IbexaTaxonomies\EventListener\HideEntryTabsSubscriber;
use Masilia\IbexaTaxonomies\View\TaxonomyOfLocation;
use PHPUnit\Framework\TestCase;

final class HideEntryTabsSubscriberTest extends TestCase
{
    /** @return list<string> the tabs left in the group after the event */
    private function tabsAfter(string $group, string $contentType, array $present = ['fields', 'locations', 'relations', 'versions', 'translations']): array
    {
        $tabs = [];
        foreach ($present as $identifier) {
            $tabs[$identifier] = $this->createStub(TabInterface::class);
        }
        $event = new TabGroupEvent();
        $event->setData(new TabGroup($group, $tabs));
        $event->setParameters(['content' => new Content(['contentType' => new ContentType(['identifier' => $contentType])])]);

        (new HideEntryTabsSubscriber(new TaxonomyOfLocation(ConfigurationFactory::tags())))->onTabGroupPreRender($event);

        return array_keys($event->getData()->getTabs());
    }

    public function testAnEntryHasNoLocationsRelationsOrVersionsTab(): void
    {
        self::assertSame(['fields', 'translations'], $this->tabsAfter('location-view', 'taxonomy_entry_tags'));
    }

    public function testOtherContentsAndOtherGroupsKeepAllTheirTabs(): void
    {
        self::assertCount(5, $this->tabsAfter('location-view', 'article'));
        self::assertCount(5, $this->tabsAfter('content-edit', 'taxonomy_entry_tags'));
    }

    public function testATabThatIsNotThereIsNotAnError(): void
    {
        self::assertSame(['fields'], $this->tabsAfter('location-view', 'taxonomy_entry_tags', ['fields']));
    }
}
