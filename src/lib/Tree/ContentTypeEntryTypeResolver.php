<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tree;

use Closure;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Repository;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerType;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Finds the marker field in the content types. The map is read once per request and kept in the cache under one tag; a content type that is
 * published or deleted purges it.
 *
 * @internal
 */
final class ContentTypeEntryTypeResolver implements EntryTypeResolver
{
    public const string TAG = 'masilia-taxonomy-entry-types';
    private const string KEY = 'masilia_taxonomy_entry_types';

    /** @var array<string, list<string>>|null */
    private ?array $map = null;

    /**
     * The repository services come as closures: the configuration is needed by the limitation types, which the repository itself loads, so
     * building the repository here would be a cycle.
     *
     * @param Closure(): ContentTypeService $contentTypeService
     * @param Closure(): Repository         $repository
     */
    public function __construct(
        private readonly Closure $contentTypeService,
        private readonly Closure $repository,
        private readonly ?TagAwareCacheInterface $cache = null,
    ) {
    }

    public function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $read = fn (): array => $this->read();

        return $this->map = $this->cache === null
            ? $read()
            : $this->cache->get(self::KEY, static function (ItemInterface $item) use ($read): array {
                $item->tag(self::TAG);

                return $read();
            });
    }

    public function typeOf(string $taxonomy): ?string
    {
        return $this->map()[$taxonomy][0] ?? null;
    }

    public function taxonomyOf(string $contentTypeIdentifier): ?string
    {
        foreach ($this->map() as $taxonomy => $types) {
            if (\in_array($contentTypeIdentifier, $types, true)) {
                return $taxonomy;
            }
        }

        return null;
    }

    public function purge(): void
    {
        $this->map = null;
        $this->cache?->invalidateTags([self::TAG]);
    }

    /** @return array<string, list<string>> */
    private function read(): array
    {
        $contentTypeService = ($this->contentTypeService)();

        return ($this->repository)()->sudo(static function () use ($contentTypeService): array {
            $map = [];
            foreach ($contentTypeService->loadContentTypeGroups() as $group) {
                foreach ($contentTypeService->loadContentTypes($group) as $type) {
                    foreach ($type->getFieldDefinitionsOfType(EntryMarkerType::IDENTIFIER) as $definition) {
                        $taxonomy = $definition->getFieldSettings()['taxonomy'] ?? '';
                        // A content type is in several groups: it is listed once.
                        if (\is_string($taxonomy) && $taxonomy !== '' && !\in_array($type->identifier, $map[$taxonomy] ?? [], true)) {
                            $map[$taxonomy][] = $type->identifier;
                        }
                    }
                }
            }

            return $map;
        });
    }
}
