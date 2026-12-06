<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Persistence;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/**
 * Reads and writes masilia_taxonomy_entries. The tree is a nested set (lft / rgt / level) so that a subtree is one range query;
 * parent_id is the truth, and the set is rebuilt from it after each structural change (the trees of a taxonomy are small).
 *
 * @internal
 */
class EntryGateway
{
    public const string TABLE = 'masilia_taxonomy_entries';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function findById(int $id): ?TaxonomyEntry
    {
        return $this->findByIds([$id])[$id] ?? null;
    }

    public function findByIdentifier(string $taxonomy, string $identifier): ?TaxonomyEntry
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE taxonomy = :taxonomy AND identifier = :identifier',
            ['taxonomy' => $taxonomy, 'identifier' => $identifier],
        );

        return $row === false ? null : $this->hydrate([$row])[0];
    }

    public function findByRemoteId(string $remoteId): ?TaxonomyEntry
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE remote_id = :remote', ['remote' => $remoteId]);

        return $row === false ? null : $this->hydrate([$row])[0];
    }

    /** The entry whose content is this one, or null (the content is not an entry of a taxonomy). */
    public function findByContentId(int $contentId): ?TaxonomyEntry
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE content_id = :content', ['content' => $contentId]);

        return $row === false ? null : $this->hydrate([$row])[0];
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, TaxonomyEntry>
     */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE id IN (:ids) ORDER BY taxonomy, lft',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $entries = [];
        foreach ($this->hydrate($rows) as $entry) {
            $entries[$entry->id] = $entry;
        }

        return $entries;
    }

    /** @return list<TaxonomyEntry> in tree order */
    public function findAll(string $taxonomy, int $offset = 0, ?int $limit = null): array
    {
        $sql = 'SELECT * FROM '.self::TABLE.' WHERE taxonomy = :taxonomy ORDER BY lft';
        if ($limit !== null) {
            $sql .= sprintf(' LIMIT %d OFFSET %d', max(0, $limit), max(0, $offset));
        } elseif ($offset > 0) {
            $sql .= sprintf(' LIMIT 18446744073709551615 OFFSET %d', $offset);
        }

        return $this->hydrate($this->connection->fetchAllAssociative($sql, ['taxonomy' => $taxonomy]));
    }

    public function count(string $taxonomy): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE.' WHERE taxonomy = :taxonomy', ['taxonomy' => $taxonomy]);
    }

    /** @return list<TaxonomyEntry> */
    public function findChildren(string $taxonomy, ?int $parentId): array
    {
        $rows = $parentId === null
            ? $this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' WHERE taxonomy = :taxonomy AND parent_id IS NULL ORDER BY lft', ['taxonomy' => $taxonomy])
            : $this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' WHERE taxonomy = :taxonomy AND parent_id = :parent ORDER BY lft', ['taxonomy' => $taxonomy, 'parent' => $parentId]);

        return $this->hydrate($rows);
    }

    /** @return list<TaxonomyEntry> */
    public function findDescendants(TaxonomyEntry $entry): array
    {
        $row = $this->connection->fetchAssociative('SELECT lft, rgt FROM '.self::TABLE.' WHERE id = :id', ['id' => $entry->id]);
        if ($row === false) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE taxonomy = :taxonomy AND lft > :lft AND rgt < :rgt ORDER BY lft',
            ['taxonomy' => $entry->taxonomy, 'lft' => $row['lft'], 'rgt' => $row['rgt']],
        );

        return $this->hydrate($rows);
    }

    /** @return list<int> the ids of the entry and of everything below it */
    public function findSubtreeIds(int $id): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT d.id FROM '.self::TABLE.' d INNER JOIN '.self::TABLE.' e ON e.taxonomy = d.taxonomy AND d.lft >= e.lft AND d.rgt <= e.rgt WHERE e.id = :id',
            ['id' => $id],
        );

        return array_map('intval', $ids);
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $descriptions
     */
    public function insert(string $taxonomy, string $identifier, ?int $parentId, string $mainLanguage, array $names, ?string $icon, ?string $color, ?string $remoteId, array $descriptions = [], ?int $imageContentId = null, ?int $contentId = null): int
    {
        $this->connection->insert(self::TABLE, [
            'taxonomy' => $taxonomy,
            'identifier' => $identifier,
            'parent_id' => $parentId,
            'main_language' => $mainLanguage,
            'names' => json_encode($names, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'icon' => $icon,
            'color' => $color,
            'remote_id' => $remoteId,
            'descriptions' => $descriptions === [] ? null : json_encode($descriptions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'image_content_id' => $imageContentId,
            'content_id' => $contentId,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /** @param array<string, mixed> $values the columns to change (names is an array) */
    public function update(int $id, array $values): void
    {
        if (isset($values['names']) && is_array($values['names'])) {
            $values['names'] = json_encode($values['names'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('descriptions', $values) && is_array($values['descriptions'])) {
            $values['descriptions'] = $values['descriptions'] === [] ? null : json_encode($values['descriptions'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        $this->connection->update(self::TABLE, $values, ['id' => $id]);
    }

    /** @param list<int> $ids */
    public function delete(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE id IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
    }

    /** Recomputes lft, rgt and level of a whole taxonomy from parent_id; siblings are ordered by their name in the main language. */
    public function rebuild(string $taxonomy): void
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, parent_id, identifier, main_language, names FROM '.self::TABLE.' WHERE taxonomy = :taxonomy',
            ['taxonomy' => $taxonomy],
        );

        $byParent = [];
        foreach ($rows as $row) {
            $names = json_decode((string) $row['names'], true);
            $names = \is_array($names) ? $names : [];
            $row['sort'] = mb_strtolower((string) ($names[$row['main_language']] ?? $row['identifier']));
            $byParent[$row['parent_id'] === null ? 0 : (int) $row['parent_id']][] = $row;
        }
        foreach ($byParent as &$siblings) {
            usort($siblings, static fn (array $a, array $b): int => [$a['sort'], (int) $a['id']] <=> [$b['sort'], (int) $b['id']]);
        }
        unset($siblings);

        $counter = 0;
        $positions = [];
        $walk = function (int $parent, int $level) use (&$walk, &$counter, &$positions, $byParent): void {
            foreach ($byParent[$parent] ?? [] as $row) {
                $id = (int) $row['id'];
                $lft = ++$counter;
                $walk($id, $level + 1);
                $positions[$id] = [$lft, ++$counter, $level];
            }
        };
        $walk(0, 1);

        foreach ($positions as $id => [$lft, $rgt, $level]) {
            $this->connection->update(self::TABLE, ['lft' => $lft, 'rgt' => $rgt, 'level' => $level], ['id' => $id]);
        }
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $descriptions
     */
    public function insertAndRebuild(string $taxonomy, string $identifier, ?int $parentId, string $mainLanguage, array $names, ?string $icon, ?string $color, ?string $remoteId, array $descriptions = [], ?int $imageContentId = null, ?int $contentId = null): int
    {
        $id = 0;
        $this->transactional(function () use (&$id, $taxonomy, $identifier, $parentId, $mainLanguage, $names, $icon, $color, $remoteId, $descriptions, $imageContentId, $contentId): void {
            $id = $this->insert($taxonomy, $identifier, $parentId, $mainLanguage, $names, $icon, $color, $remoteId, $descriptions, $imageContentId, $contentId);
            $this->rebuild($taxonomy);
        });

        return $id;
    }

    public function transactional(\Closure $callback): void
    {
        $this->connection->beginTransaction();
        try {
            $callback();
            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<TaxonomyEntry>
     */
    private function hydrate(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $paths = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT d.id AS entry_id, a.id AS ancestor_id FROM '.self::TABLE.' d INNER JOIN '.self::TABLE.' a ON a.taxonomy = d.taxonomy AND a.lft < d.lft AND a.rgt > d.rgt WHERE d.id IN (:ids) ORDER BY a.lft',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        ) as $link) {
            $paths[(int) $link['entry_id']][] = (int) $link['ancestor_id'];
        }

        $entries = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $names = json_decode((string) $row['names'], true);
            $names = \is_array($names) ? $names : [];
            $descriptions = json_decode((string) ($row['descriptions'] ?? ''), true);
            $descriptions = \is_array($descriptions) ? $descriptions : [];
            $entries[] = new TaxonomyEntry(
                $id,
                (string) $row['taxonomy'],
                (string) $row['identifier'],
                $names,
                (string) $row['main_language'],
                $row['parent_id'] === null ? null : (int) $row['parent_id'],
                (int) $row['level'],
                $paths[$id] ?? [],
                $row['icon'] === null ? null : (string) $row['icon'],
                $row['color'] === null ? null : (string) $row['color'],
                $row['remote_id'] === null ? null : (string) $row['remote_id'],
                $descriptions,
                ($row['image_content_id'] ?? null) === null ? null : (int) $row['image_content_id'],
                ($row['content_id'] ?? null) === null ? null : (int) $row['content_id'],
            );
        }

        return $entries;
    }
}
