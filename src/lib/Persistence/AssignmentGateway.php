<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Persistence;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Ibexa\Contracts\Core\FieldType\StorageGatewayInterface;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntryAssignment;
use Throwable;

/**
 * Reads and writes masilia_taxonomy_assignments: which entries a version of a content has, through which field row.
 *
 * @internal
 */
class AssignmentGateway implements StorageGatewayInterface
{
    public const string TABLE = 'masilia_taxonomy_assignments';

    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<TaxonomyEntryAssignment> */
    public function findByVersion(int $contentId, int $versionNo): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT entry_id, content_id, version_no, field_id FROM '.self::TABLE.' WHERE content_id = :content AND version_no = :version ORDER BY id',
            ['content' => $contentId, 'version' => $versionNo],
        );

        return array_map(static fn (array $row): TaxonomyEntryAssignment => new TaxonomyEntryAssignment((int) $row['entry_id'], (int) $row['content_id'], (int) $row['version_no'], (int) $row['field_id']), $rows);
    }

    /** @return list<int> the entry ids, in the order they were given */
    public function findEntryIds(int $fieldId, int $versionNo): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT entry_id FROM '.self::TABLE.' WHERE field_id = :field AND version_no = :version ORDER BY id',
            ['field' => $fieldId, 'version' => $versionNo],
        ));
    }

    /** @return list<int> the ids of the entries that have at least one assignment */
    public function findDistinctEntryIds(): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT DISTINCT entry_id FROM '.self::TABLE.' ORDER BY entry_id'));
    }

    /** @param list<int> $entryIds */
    public function replace(int $contentId, int $versionNo, int $fieldId, array $entryIds): void
    {
        $this->connection->beginTransaction();
        try {
            $this->delete($fieldId, $versionNo);
            foreach (array_values(array_unique($entryIds)) as $entryId) {
                $this->connection->insert(self::TABLE, [
                    'entry_id' => $entryId,
                    'content_id' => $contentId,
                    'version_no' => $versionNo,
                    'field_id' => $fieldId,
                ]);
            }
            $this->connection->commit();
        } catch (Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }
    }

    public function delete(int $fieldId, int $versionNo): void
    {
        $this->connection->delete(self::TABLE, ['field_id' => $fieldId, 'version_no' => $versionNo]);
    }

    /** @param list<int> $entryIds */
    public function deleteByEntries(array $entryIds): void
    {
        if ($entryIds === []) {
            return;
        }
        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE entry_id IN (:ids)', ['ids' => $entryIds], ['ids' => ArrayParameterType::INTEGER]);
    }

    /**
     * The contents that use one of the entries, by their current (published) version.
     *
     * @param list<int> $entryIds
     *
     * @return list<int>
     */
    public function findContentIds(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT a.content_id FROM '.self::TABLE.' a INNER JOIN ibexa_content c ON c.id = a.content_id AND c.current_version = a.version_no WHERE a.entry_id IN (:ids) ORDER BY a.content_id',
            ['ids' => $entryIds],
            ['ids' => ArrayParameterType::INTEGER],
        ));
    }

    /** @return list<int> the contents that have the entry in any of their versions */
    public function contentIdsByEntry(int $entryId): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT DISTINCT content_id FROM '.self::TABLE.' WHERE entry_id = :entry ORDER BY content_id', ['entry' => $entryId]));
    }

    /**
     * Gives the contents another entry in the place of one (every version of them: the field is read from this table).
     *
     * @param list<int> $contentIds
     *
     * @return int the rows changed
     */
    public function repoint(int $fromEntryId, int $toEntryId, array $contentIds): int
    {
        if ($contentIds === []) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET entry_id = :to WHERE entry_id = :from AND content_id IN (:ids)',
            ['to' => $toEntryId, 'from' => $fromEntryId, 'ids' => $contentIds],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /** @return list<array{content_id: int, version_no: int, field_id: int}> every assignment of the entry, in every version */
    public function rowsOfEntry(int $entryId): array
    {
        $rows = [];
        foreach ($this->connection->fetchAllAssociative('SELECT content_id, version_no, field_id FROM '.self::TABLE.' WHERE entry_id = :entry ORDER BY content_id, version_no, field_id', ['entry' => $entryId]) as $row) {
            $rows[] = ['content_id' => (int) $row['content_id'], 'version_no' => (int) $row['version_no'], 'field_id' => (int) $row['field_id']];
        }

        return $rows;
    }

    /**
     * The id of the field of another definition in the same version and language as a field: the field that takes the entries of a content when
     * they pass from one taxonomy to another. Null when that version has no such field (it was added to the type after the version was made).
     */
    public function siblingFieldId(int $fieldId, int $versionNo, int $definitionId): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT t.id FROM ibexa_content_field s INNER JOIN ibexa_content_field t ON t.contentobject_id = s.contentobject_id AND t.version = s.version AND t.language_code = s.language_code AND t.content_type_field_definition_id = :definition WHERE s.id = :field AND s.version = :version ORDER BY t.id LIMIT 1',
            ['definition' => $definitionId, 'field' => $fieldId, 'version' => $versionNo],
        );

        return $id === false ? null : (int) $id;
    }

    /**
     * Gives an assignment another entry and another field. When the target already has it (a merge), the row is simply dropped.
     *
     * @return bool false when the row was dropped because the target had it
     */
    public function moveRow(int $fromEntryId, int $contentId, int $versionNo, int $fieldId, int $toEntryId, int $toFieldId): bool
    {
        $key = ['content' => $contentId, 'version' => $versionNo];
        $exists = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM '.self::TABLE.' WHERE entry_id = :entry AND content_id = :content AND version_no = :version AND field_id = :field',
            [...$key, 'entry' => $toEntryId, 'field' => $toFieldId],
        );
        if ((int) $exists > 0) {
            $this->dropRow($fromEntryId, $contentId, $versionNo, $fieldId);

            return false;
        }
        $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET entry_id = :to, field_id = :to_field WHERE entry_id = :from AND content_id = :content AND version_no = :version AND field_id = :field',
            [...$key, 'to' => $toEntryId, 'to_field' => $toFieldId, 'from' => $fromEntryId, 'field' => $fieldId],
        );

        return true;
    }

    public function dropRow(int $entryId, int $contentId, int $versionNo, int $fieldId): void
    {
        $this->connection->executeStatement(
            'DELETE FROM '.self::TABLE.' WHERE entry_id = :entry AND content_id = :content AND version_no = :version AND field_id = :field',
            ['entry' => $entryId, 'content' => $contentId, 'version' => $versionNo, 'field' => $fieldId],
        );
    }

    /**
     * @param list<int> $entryIds
     *
     * @return array<int, int>
     */
    public function countByEntry(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }
        $counts = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT a.entry_id, COUNT(DISTINCT a.content_id) AS total FROM '.self::TABLE.' a INNER JOIN ibexa_content c ON c.id = a.content_id AND c.current_version = a.version_no WHERE a.entry_id IN (:ids) GROUP BY a.entry_id',
            ['ids' => $entryIds],
            ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $counts[(int) $row['entry_id']] = (int) $row['total'];
        }

        return $counts;
    }

    /** @param list<int> $entryIds */
    public function countContents(array $entryIds): int
    {
        return \count($this->findContentIds($entryIds));
    }
}
