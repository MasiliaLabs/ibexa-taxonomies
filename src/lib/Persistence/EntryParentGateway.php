<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerType;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;

/**
 * Reads and writes the parent that the marker field of an entry holds, in the published version of its content. The location tree is
 * the truth; the parent in the field is a copy of it, written here when an entry is created, published or moved (a move must not make a
 * version, so the field is written directly) and rewritten by `masilia:taxonomies:check --fix`. The content in the persistence cache
 * of Ibexa is dropped after a write.
 *
 * @internal
 */
class EntryParentGateway
{
    private const string FIELD_TABLE = 'ibexa_content_field';

    private const string CONTENT_TABLE = 'ibexa_content';

    /** The tag of a content in the persistence cache of Ibexa (`ibexa.core.persistence.cache.tag_patterns.content`, no prefix on a tag). */
    private const string CONTENT_TAG = 'c-%d';

    public function __construct(
        private readonly Connection $connection,
        private readonly TagAwareAdapterInterface $cache,
    ) {
    }

    /** The parent entry (a content id) of the published version, null for a root or when there is no value. */
    public function find(int $contentId): ?int
    {
        $parent = $this->connection->fetchOne(
            'SELECT f.data_int FROM '.self::FIELD_TABLE.' f JOIN '.self::CONTENT_TABLE.' c ON c.id = f.contentobject_id AND f.version = c.current_version WHERE f.contentobject_id = :content AND f.data_type_string = :type',
            ['content' => $contentId, 'type' => EntryMarkerType::IDENTIFIER],
        );

        return $parent === false || $parent === null || (int) $parent < 1 ? null : (int) $parent;
    }

    /** @return array<int, int|null> the parent of every content that has a marker value, by content id */
    public function findAll(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT f.contentobject_id, f.data_int FROM '.self::FIELD_TABLE.' f JOIN '.self::CONTENT_TABLE.' c ON c.id = f.contentobject_id AND f.version = c.current_version WHERE f.data_type_string = :type',
            ['type' => EntryMarkerType::IDENTIFIER],
        );
        $parents = [];
        foreach ($rows as $row) {
            $parents[(int) $row['contentobject_id']] = $row['data_int'] === null || (int) $row['data_int'] < 1 ? null : (int) $row['data_int'];
        }

        return $parents;
    }

    /** Drops what the persistence cache holds of a content (after its fields were changed in the database). */
    public function forgetContent(int $contentId): void
    {
        $this->cache->invalidateTags([sprintf(self::CONTENT_TAG, $contentId)]);
    }

    public function update(int $contentId, ?int $parentId): void
    {
        $this->connection->executeStatement(
            'UPDATE '.self::FIELD_TABLE.' SET data_int = :parent WHERE contentobject_id = :content AND data_type_string = :type AND version = (SELECT current_version FROM '.self::CONTENT_TABLE.' WHERE id = :content)',
            ['parent' => $parentId, 'content' => $contentId, 'type' => EntryMarkerType::IDENTIFIER],
            ['parent' => $parentId === null ? ParameterType::NULL : ParameterType::INTEGER],
        );
        $this->forgetContent($contentId);
    }
}
