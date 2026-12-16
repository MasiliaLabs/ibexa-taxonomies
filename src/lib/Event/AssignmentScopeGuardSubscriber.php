<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Event;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Events\Content\BeforePublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\FieldType\AssignmentType;
use Masilia\IbexaTaxonomies\FieldType\Value;
use Masilia\IbexaTaxonomies\Scope\ContentScope;
use Masilia\IbexaTaxonomies\Tree\EntryReader;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A content takes the entries of its own site: publishing a version whose assignment field holds an entry of another site (of a taxonomy
 * that has entries per site) is refused, whatever the way in (form, REST, PHP API, migration, assistant). A content that is in no site, and an
 * entry that is in none (not split yet), are left alone.
 *
 * @internal
 */
final readonly class AssignmentScopeGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private TaxonomyConfigurationInterface $configuration,
        private EntryReader $entries,
        private ContentScope $contentScope,
        private ContentService $contentService,
        private ContentTypeService $contentTypeService,
        private Repository $repository,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [BeforePublishVersionEvent::class => ['onBeforePublish', 10]];
    }

    public function onBeforePublish(BeforePublishVersionEvent $event): void
    {
        $version = $event->getVersionInfo();
        [$content, $type] = $this->repository->sudo(fn (): array => [
            $this->contentService->loadContentByVersionInfo($version),
            $this->contentTypeService->loadContentType($version->getContentInfo()->contentTypeId),
        ]);

        foreach ($type->getFieldDefinitionsOfType(AssignmentType::IDENTIFIER) as $definition) {
            $taxonomy = (string) ($definition->getFieldSettings()['taxonomy'] ?? '');
            $value = $content->getFieldValue($definition->identifier);
            if ($taxonomy === '' || !$this->configuration->isScoped($taxonomy) || !$value instanceof Value || $value->entryIds === []) {
                continue;
            }
            // A content with a location in several sites may carry the entries of each.
            $sites = $this->contentScope->scopesOfVersion($taxonomy, $version);
            if ($sites === []) {
                continue;
            }
            foreach ($this->entries->findMany($value->entryIds) as $entry) {
                if ($entry->scope !== null && !\in_array($entry->scope, $sites, true)) {
                    throw new InvalidArgumentException($definition->identifier, sprintf('The entry "%s" belongs to another site (%s) than this content (%s).', $entry->getName(), $entry->scope, implode(', ', $sites)));
                }
            }
        }
    }
}
