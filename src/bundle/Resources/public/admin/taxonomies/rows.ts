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

/** What a drag carries and where it can drop: the ids of the dragged entry and of a drop place (an entry, or the top level). */
export const dragId = (id: number): string => `entry-${id}`;
export const dropId = (id: number | null): string => (id === null ? 'into-root' : `into-${id}`);

/** The entry of a drag id (`entry-12`), or null. */
export function entryOfDrag(id: string | number): number | null {
    const match = /^entry-(\d+)$/.exec(String(id));

    return match === null ? null : Number(match[1]);
}

/** The place of a drop id: an entry id, `null` for the top level, `undefined` when it is not a drop place. */
export function placeOfDrop(id: string | number): number | null | undefined {
    if (id === 'into-root') {
        return null;
    }
    const match = /^into-(\d+)$/.exec(String(id));

    return match === null ? undefined : Number(match[1]);
}

/**
 * Whether the dragged entry may be dropped on a place (an entry, or null for the top level): not on itself or below itself, and
 * not where it already is.
 */
export function canMoveTo(entries: readonly EntryDto[], movingId: number, place: number | null): boolean {
    const moving = entries.find((entry) => entry.id === movingId);
    if (moving === undefined || moving.parentId === place) {
        return false;
    }

    return place === null || !subtreeIds(entries, movingId).has(place);
}

/** The address of the create form of an entry, below `parentId` (null: at the top). */
export function newAddress(newUrl: string, parentId: number | null): string {
    return parentId === null ? newUrl : `${newUrl}${newUrl.includes('?') ? '&' : '?'}parent=${parentId}`;
}

/** The address of the edit form of an entry: the server gives the address for entry 0, the id is put in. */
export function editAddress(editUrl: string, id: number): string {
    return editUrl.replace(/\/entries\/0\/edit/, `/entries/${id}/edit`);
}
