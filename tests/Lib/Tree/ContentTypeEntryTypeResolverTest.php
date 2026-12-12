<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Tree;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\ContentTypeGroup;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\IbexaTaxonomies\Tree\ContentTypeEntryTypeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/** The content types that carry the marker field are the entry types of their taxonomy. */
final class ContentTypeEntryTypeResolverTest extends TestCase
{
    private int $scans = 0;

    private function type(string $identifier, ?string $taxonomy): ContentType
    {
        $fields = $taxonomy === null ? [] : [new FieldDefinition(['identifier' => 'marker', 'fieldTypeIdentifier' => 'masilia_taxonomy_entry', 'fieldSettings' => ['taxonomy' => $taxonomy]])];

        return new ContentType(['identifier' => $identifier, 'fieldDefinitions' => new FieldDefinitionCollection($fields)]);
    }

    private function resolver(?TagAwareAdapter $cache = null, ?array $types = null): ContentTypeEntryTypeResolver
    {
        $types ??= [$this->type('article', null), $this->type('tag_entry', 'tags'), $this->type('cat_entry', 'categories')];
        $service = $this->createStub(ContentTypeService::class);
        // two groups list the same type: it must be counted once
        $service->method('loadContentTypeGroups')->willReturn([new ContentTypeGroup(['id' => 1]), new ContentTypeGroup(['id' => 2])]);
        $service->method('loadContentTypes')->willReturnCallback(function () use ($types): array {
            ++$this->scans;

            return $types;
        });
        $repository = $this->createStub(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback());

        return new ContentTypeEntryTypeResolver(static fn (): ContentTypeService => $service, static fn (): Repository => $repository, $cache);
    }

    public function testTheMapComesFromTheMarkerFields(): void
    {
        $resolver = $this->resolver();

        self::assertSame(['tags' => ['tag_entry'], 'categories' => ['cat_entry']], $resolver->map());
        self::assertSame('tag_entry', $resolver->typeOf('tags'));
        self::assertNull($resolver->typeOf('ghosts'));
        self::assertSame('categories', $resolver->taxonomyOf('cat_entry'));
        self::assertNull($resolver->taxonomyOf('article'));
    }

    public function testTheMapIsReadOncePerRequestAndAgainAfterAPurge(): void
    {
        $resolver = $this->resolver();
        $resolver->map();
        $resolver->map();
        self::assertSame(2, $this->scans, 'one scan: one call per group');

        $resolver->purge();
        $resolver->map();
        self::assertSame(4, $this->scans);
    }

    public function testTheCacheServesAnotherRequestUntilAPurge(): void
    {
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $this->resolver($cache)->map();
        $before = $this->scans;

        self::assertSame('tag_entry', $this->resolver($cache)->typeOf('tags'));
        self::assertSame($before, $this->scans, 'read from the cache');

        $this->resolver($cache)->purge();
        $this->resolver($cache)->map();
        self::assertGreaterThan($before, $this->scans);
    }

    public function testTwoTypesForOneTaxonomyAreBothReported(): void
    {
        $resolver = $this->resolver(null, [$this->type('tag_entry', 'tags'), $this->type('tag_entry_2', 'tags')]);

        self::assertSame(['tags' => ['tag_entry', 'tag_entry_2']], $resolver->map());
    }
}
