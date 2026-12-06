import type { EntryDto } from './types';

/** The name of an entry in a language, else in its main language, else its identifier. */
export function nameOf(entry: EntryDto, language: string): string {
    return entry.names[language] ?? entry.names[entry.mainLanguage] ?? entry.identifier;
}

/** The ids of an entry and of everything below it. */
export function subtreeIds(entries: readonly EntryDto[], id: number): Set<number> {
    const ids = new Set<number>([id]);
    // The entries come in tree order, but do not rely on it.
    let grew = true;
    while (grew) {
        grew = false;
        for (const entry of entries) {
            if (entry.parentId !== null && ids.has(entry.parentId) && !ids.has(entry.id)) {
                ids.add(entry.id);
                grew = true;
            }
        }
    }

    return ids;
}

/**
 * The rows that match a search, with their ancestors (so a match keeps its place in the tree). An empty search shows everything.
 */
export function visibleEntries(entries: readonly EntryDto[], query: string, language: string): EntryDto[] {
    const needle = query.trim().toLowerCase();
    if (needle === '') {
        return [...entries];
    }

    const byId = new Map(entries.map((entry) => [entry.id, entry]));
    const keep = new Set<number>();
    for (const entry of entries) {
        const haystack = [entry.identifier, nameOf(entry, language), ...Object.values(entry.names)].join(' ').toLowerCase();
        if (haystack.includes(needle)) {
            let current: EntryDto | undefined = entry;
            while (current !== undefined && !keep.has(current.id)) {
                keep.add(current.id);
                current = current.parentId === null ? undefined : byId.get(current.parentId);
            }
        }
    }

    return entries.filter((entry) => keep.has(entry.id));
}

/** The places an entry can move to: every entry but itself and what is below it, each labelled with its level. */
export function parentOptions(entries: readonly EntryDto[], movingId: number | null, language: string): Array<{ value: string; label: string }> {
    const excluded = movingId === null ? new Set<number>() : subtreeIds(entries, movingId);

    return entries
        .filter((entry) => !excluded.has(entry.id))
        .map((entry) => ({ value: String(entry.id), label: `${'— '.repeat(Math.max(0, entry.level - 1))}${nameOf(entry, language)}` }));
}

/** An identifier suggested by a name: lower case, words joined with "-". */
export function slugify(name: string): string {
    return name
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 100);
}
