<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

/**
 * One entry of a taxonomy (a tag, a category): a node of the tree of its taxonomy. An entry is a content item and its id is the id of
 * that content; its parent is the entry whose content is the parent location.
 */
final readonly class TaxonomyEntry
{
    /**
     * @param array<string, string> $names        the name per language code
     * @param list<int>             $path         the ids of the ancestors, root first (the entry itself excluded)
     * @param array<string, string> $descriptions the description per language code (may be empty)
     * @param bool                  $hidden       whether the location is hidden (or below a hidden one): the entry stays valid on the contents that use it, but is not offered
     * @param string|null           $scope        the scope (site group) whose branch holds the entry, null in a taxonomy that is global
     */
    public function __construct(
        public int $id,
        public string $taxonomy,
        public string $identifier,
        public array $names,
        public string $mainLanguageCode,
        public ?int $parentId,
        public int $level,
        public array $path = [],
        public ?string $remoteId = null,
        public array $descriptions = [],
        public ?int $imageContentId = null,
        public bool $hidden = false,
        public ?string $scope = null,
    ) {
    }

    /** The name in the language asked for, else in the main language, else the identifier. */
    /** Whether the entry is the root or below it: a root of 0 means the whole taxonomy. */
    public function isWithin(int $rootId): bool
    {
        return $rootId === 0 || $this->id === $rootId || \in_array($rootId, $this->path, true);
    }

    /** The description in the language asked for, else in the main language, else null. */
    public function getDescription(?string $languageCode = null): ?string
    {
        if ($languageCode !== null && isset($this->descriptions[$languageCode])) {
            return $this->descriptions[$languageCode];
        }

        return $this->descriptions[$this->mainLanguageCode] ?? (array_values($this->descriptions)[0] ?? null);
    }

    public function getName(?string $languageCode = null): string
    {
        if ($languageCode !== null && isset($this->names[$languageCode])) {
            return $this->names[$languageCode];
        }

        return $this->names[$this->mainLanguageCode] ?? $this->identifier;
    }
}
