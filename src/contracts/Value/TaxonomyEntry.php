<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

/** One entry of a taxonomy (a tag, a category): a node of the tree of its taxonomy. */
final readonly class TaxonomyEntry
{
    /**
     * @param array<string, string> $names    the name per language code
     * @param list<int>             $path     the ids of the ancestors, root first (the entry itself excluded)
     * @param array<string, string> $descriptions the description per language code (may be empty)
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
        public ?string $icon = null,
        public ?string $color = null,
        public ?string $remoteId = null,
        public array $descriptions = [],
        public ?int $imageContentId = null,
        /** The content item of the entry: where its fields live (null for an entry that has none yet) */
        public ?int $contentId = null,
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
