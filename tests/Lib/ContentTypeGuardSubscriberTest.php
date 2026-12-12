<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeAddFieldDefinitionEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforePublishContentTypeDraftEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeRemoveFieldDefinitionEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeUpdateContentTypeDraftEvent;
use Ibexa\Contracts\Core\Repository\Events\ContentType\BeforeUpdateFieldDefinitionEvent;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentTypeUpdateStruct;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinitionUpdateStruct;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaTaxonomies\DependencyInjection\Configuration;
use Masilia\IbexaTaxonomies\Configuration\TaxonomyConfiguration;
use Masilia\IbexaTaxonomies\Event\ContentTypeGuardSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class ContentTypeGuardSubscriberTest extends TestCase
{
    private ContentTypeGuardSubscriber $guard;
    private ContentTypeService&\PHPUnit\Framework\MockObject\Stub $types;
    private bool $used = false;

    protected function setUp(): void
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => 'Tags']]]);
        $entryTypes = new FakeEntryTypes(['tags' => ['taxonomy_entry_tags']]);
        $this->types = $this->createStub(ContentTypeService::class);
        $this->types->method('isContentTypeUsed')->willReturnCallback(fn (): bool => $this->used);
        $this->guard = new ContentTypeGuardSubscriber(new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class), $entryTypes), $entryTypes, $this->types);
    }

    private function draft(string $identifier): \Ibexa\Contracts\Core\Repository\Values\ContentType\ContentTypeDraft
    {
        return new \Ibexa\Core\Repository\Values\ContentType\ContentTypeDraft(['innerContentType' => new \Ibexa\Core\Repository\Values\ContentType\ContentType(['identifier' => $identifier, 'fieldDefinitions' => []])]);
    }

    private function field(string $identifier, bool $required = true, bool $translatable = false): FieldDefinition
    {
        return new \Ibexa\Core\Repository\Values\ContentType\FieldDefinition(['identifier' => $identifier, 'fieldTypeIdentifier' => 'ibexa_string', 'isRequired' => $required, 'isTranslatable' => $translatable]);
    }

    public function testTheTypeOfAnEntryCannotStopBeingAContainer(): void
    {
        $this->guard->onUpdateType(new BeforeUpdateContentTypeDraftEvent($this->draft('taxonomy_entry_tags'), new ContentTypeUpdateStruct(['isContainer' => true])));
        $this->guard->onUpdateType(new BeforeUpdateContentTypeDraftEvent($this->draft('article'), new ContentTypeUpdateStruct(['isContainer' => false])));
        $this->addToAssertionCount(1);

        $this->expectException(InvalidArgumentException::class);
        $this->guard->onUpdateType(new BeforeUpdateContentTypeDraftEvent($this->draft('taxonomy_entry_tags'), new ContentTypeUpdateStruct(['isContainer' => false])));
    }

    public function testTheFieldsAnEntryIsReadFromCannotBeRemoved(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->guard->onRemove(new BeforeRemoveFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->field('identifier')));
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testAnotherFieldCanBeRemovedAndAnotherTypeIsLeftAlone(): void
    {
        $this->guard->onRemove(new BeforeRemoveFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->field('description')));
        $this->guard->onRemove(new BeforeRemoveFieldDefinitionEvent($this->draft('article'), $this->field('identifier')));
    }

    public function testTheIdentifierCannotBeRenamedOrMadeTranslatable(): void
    {
        $struct = new FieldDefinitionUpdateStruct(['identifier' => 'slug']);
        try {
            $this->guard->onUpdate(new BeforeUpdateFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->field('identifier'), $struct));
            self::fail('a rename must be refused');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        $this->guard->onUpdate(new BeforeUpdateFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->field('identifier'), new FieldDefinitionUpdateStruct(['isTranslatable' => true])));
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testTheDescriptionMayChangeFreely(): void
    {
        $this->guard->onUpdate(new BeforeUpdateFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->field('description'), new FieldDefinitionUpdateStruct(['identifier' => 'summary', 'isRequired' => false])));
    }

    private function marker(string $taxonomy): FieldDefinition
    {
        return new \Ibexa\Core\Repository\Values\ContentType\FieldDefinition(['identifier' => 'marker', 'fieldTypeIdentifier' => 'masilia_taxonomy_entry', 'isRequired' => false, 'fieldSettings' => ['taxonomy' => $taxonomy]]);
    }

    private function draftWith(string $identifier, FieldDefinition ...$fields): \Ibexa\Contracts\Core\Repository\Values\ContentType\ContentTypeDraft
    {
        return new \Ibexa\Core\Repository\Values\ContentType\ContentTypeDraft(['innerContentType' => new \Ibexa\Core\Repository\Values\ContentType\ContentType(['identifier' => $identifier, 'fieldDefinitions' => new \Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection($fields)])]);
    }

    public function testTheMarkerStaysOnATypeThatHasContents(): void
    {
        $this->used = false;
        $this->guard->onRemove(new BeforeRemoveFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->marker('tags')));

        $this->used = true;
        $this->expectException(InvalidArgumentException::class);
        $this->guard->onRemove(new BeforeRemoveFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->marker('tags')));
    }

    public function testTheTaxonomyOfTheMarkerCannotChangeOnceTheTypeHasContents(): void
    {
        $change = new FieldDefinitionUpdateStruct(['fieldSettings' => ['taxonomy' => 'categories']]);
        $same = new FieldDefinitionUpdateStruct(['fieldSettings' => ['taxonomy' => 'tags']]);

        $this->used = true;
        $this->guard->onUpdate(new BeforeUpdateFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->marker('tags'), $same));
        $this->used = false;
        $this->guard->onUpdate(new BeforeUpdateFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->marker('tags'), $change));

        $this->used = true;
        $this->expectException(InvalidArgumentException::class);
        $this->guard->onUpdate(new BeforeUpdateFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->marker('tags'), $change));
    }

    public function testTheMarkerCannotBeRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->guard->onUpdate(new BeforeUpdateFieldDefinitionEvent($this->draft('taxonomy_entry_tags'), $this->marker('tags'), new FieldDefinitionUpdateStruct(['isRequired' => true])));
    }

    public function testANewMarkerFieldCannotBeRequired(): void
    {
        $ok = new \Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinitionCreateStruct(['fieldTypeIdentifier' => 'masilia_taxonomy_entry', 'isRequired' => false]);
        $this->guard->onAdd(new BeforeAddFieldDefinitionEvent($this->draft('x'), $ok));

        $this->expectException(InvalidArgumentException::class);
        $this->guard->onAdd(new BeforeAddFieldDefinitionEvent($this->draft('x'), new \Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinitionCreateStruct(['fieldTypeIdentifier' => 'masilia_taxonomy_entry', 'isRequired' => true])));
    }

    public function testASecondTypeCannotTakeTheTaxonomyOfAnother(): void
    {
        // the type that already holds the taxonomy, and a type without marker, are fine
        $this->guard->onPublish(new BeforePublishContentTypeDraftEvent($this->draftWith('taxonomy_entry_tags', $this->marker('tags'))));
        $this->guard->onPublish(new BeforePublishContentTypeDraftEvent($this->draftWith('article')));

        try {
            $this->guard->onPublish(new BeforePublishContentTypeDraftEvent($this->draftWith('another_tag_type', $this->marker('tags'))));
            self::fail('a second type for the same taxonomy must be refused');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('taxonomy_entry_tags', $exception->getMessage());
        }
    }
}
