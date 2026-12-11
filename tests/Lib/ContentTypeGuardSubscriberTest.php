<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib;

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

    protected function setUp(): void
    {
        $processed = (new Processor())->processConfiguration(new Configuration(), [['taxonomies' => ['tags' => 'Tags']]]);
        $this->guard = new ContentTypeGuardSubscriber(new TaxonomyConfiguration($processed['taxonomies'], [], $this->createStub(SiteAccessServiceInterface::class)));
    }

    private function draft(string $identifier): \Ibexa\Contracts\Core\Repository\Values\ContentType\ContentTypeDraft
    {
        return new \Ibexa\Core\Repository\Values\ContentType\ContentTypeDraft(['innerContentType' => new \Ibexa\Core\Repository\Values\ContentType\ContentType(['identifier' => $identifier, 'fieldDefinitions' => []])]);
    }

    private function field(string $identifier, bool $required = true, bool $translatable = false): FieldDefinition
    {
        return new \Ibexa\Core\Repository\Values\ContentType\FieldDefinition(['identifier' => $identifier, 'isRequired' => $required, 'isTranslatable' => $translatable]);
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
}
