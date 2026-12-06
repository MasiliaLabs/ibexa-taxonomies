<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaTaxonomies\Value;

/** One entry of a taxonomy (a tag, a category): a node of the tree of its taxonomy. */
final readonly class TaxonomyEntry
{
    /**
     * @param array<string, string> $names    the name per language code
     * @param list<int>             $path     the ids of the ancestors, root first (the entry itself excluded)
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
    ) {
    }

    /** The name in the language asked for, else in the main language, else the identifier. */
    public function getName(?string $languageCode = null): string
    {
        if ($languageCode !== null && isset($this->names[$languageCode])) {
            return $this->names[$languageCode];
        }

        return $this->names[$this->mainLanguageCode] ?? $this->identifier;
    }
}
