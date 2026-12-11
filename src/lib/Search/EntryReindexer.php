<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Search;

use Ibexa\Contracts\Core\Persistence\Handler as PersistenceHandler;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Core\Search\Common\BackgroundIndexer;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;

/**
 * The index of a content holds, for each taxonomy field, the entries it points to, their ancestors (what "tagged with X or below" asks)
 * and their names (full text). When an entry is renamed or moved, or goes away, those values change in every content that uses it, and
 * nothing tells the search engine: this hands those contents to the background indexer of Ibexa, which indexes them once the response
 * (or the command) is done. The legacy engine reads the database at each query, and its indexer does nothing.
 *
 * @internal
 */
final class EntryReindexer
{
    public function __construct(
        private readonly AssignmentGateway $assignments,
        private readonly BackgroundIndexer $indexer,
        private readonly PersistenceHandler $persistence,
    ) {
    }

    /**
     * @param list<int> $entryIds the entries that changed (an entry and what is below it, when a branch moved)
     *
     * @return list<int> the ids of the contents handed over
     */
    public function reindexUsersOf(array $entryIds): array
    {
        return $this->reindexContents($this->assignments->findContentIds($entryIds));
    }

    /**
     * @param list<int> $contentIds
     *
     * @return list<int>
     */
    public function reindexContents(array $contentIds): array
    {
        $handed = [];
        $handler = $this->persistence->contentHandler();
        foreach ($contentIds as $id) {
            try {
                $this->indexer->registerContent($handler->loadContentInfo($id));
                $handed[] = $id;
            } catch (NotFoundException) {
                // The content is gone: nothing to index.
            }
        }

        return $handed;
    }
}
