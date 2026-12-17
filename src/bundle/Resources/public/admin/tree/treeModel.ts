import type { NodeDto } from './types';

/** The id of the invisible root of the tree (the top level of the taxonomy). */
export const ROOT = 'root';

/**
 * The site the tree opens on: the one of the page when the user may read it, else the first one the user may read, else none ('': the
 * taxonomy has no sites).
 */
export function defaultScope(sites: readonly { scope: string }[], pageScope: string | null | undefined): string {
    if (pageScope !== null && pageScope !== undefined && sites.some((site) => site.scope === pageScope)) {
        return pageScope;
    }

    return sites[0]?.scope ?? '';
}

/** What the server is asked to do with entries that were dropped: under a parent, or next to a sibling. */
export interface MoveRequest {
    ids: number[];
    parentId: number | null;
    siblingId?: number;
    position?: 'prev' | 'next';
}

/** Where the library says a drop landed: the item it is on and, between two items, the index among the children (the dragged ones left). */
export interface DropTarget {
    itemId: string;
    insertionIndex?: number;
}

/**
 * The request a drop makes. On an item: under it (at the end). Between two items: before the one that follows, or after the last one; the
 * dragged entries are counted out of the siblings, because the library counts the index after they left. Placed after a sibling, several
 * entries are sent in reverse so that each lands right after it and they end up in the order they were dragged.
 */
export function moveRequestFor(dragged: readonly number[], target: DropTarget, childrenOf: (parentItemId: string) => readonly string[]): MoveRequest {
    const parentId = target.itemId === ROOT ? null : Number(target.itemId);
    if (target.insertionIndex === undefined) {
        return { ids: [...dragged], parentId };
    }

    const siblings = childrenOf(target.itemId).map(Number).filter((id) => !dragged.includes(id));
    if (siblings.length === 0) {
        return { ids: [...dragged], parentId };
    }
    const index = Math.min(Math.max(target.insertionIndex, 0), siblings.length);
    if (index < siblings.length) {
        return { ids: [...dragged], parentId, siblingId: siblings[index], position: 'prev' };
    }

    return { ids: [...dragged].reverse(), parentId, siblingId: siblings[siblings.length - 1], position: 'next' };
}

/** An entry cannot be dropped on itself or below itself: walks up from the target through the parents of the entries known. */
export function dropsIntoItself(dragged: readonly number[], targetItemId: string, parentOf: ReadonlyMap<number, number | null>): boolean {
    let cursor: number | null = targetItemId === ROOT ? null : Number(targetItemId);
    const seen = new Set<number>();
    while (cursor !== null && !seen.has(cursor)) {
        if (dragged.includes(cursor)) {
            return true;
        }
        seen.add(cursor);
        cursor = parentOf.get(cursor) ?? null;
    }

    return false;
}

/** The text of a search, or null while it is too short to search (the server wants two characters). */
export function searchTerm(text: string): string | null {
    const term = text.trim();

    return term.length >= 2 ? term : null;
}

/** The ancestors of an entry to open so that it shows: from the levels the server sent, each parent that has the entry or a child on the way. */
export function ancestorsOf(id: number, parentOf: ReadonlyMap<number, number | null>): number[] {
    const out: number[] = [];
    let cursor = parentOf.get(id) ?? null;
    while (cursor !== null && !out.includes(cursor)) {
        out.unshift(cursor);
        cursor = parentOf.get(cursor) ?? null;
    }

    return out;
}

/** The parents of the entries of some levels (the server gives the children by parent id). */
export function parentsOf(levels: Readonly<Record<string, readonly NodeDto[]>>): Map<number, number | null> {
    const map = new Map<number, number | null>();
    for (const nodes of Object.values(levels)) {
        for (const node of nodes) {
            map.set(node.id, node.parentId);
        }
    }

    return map;
}

/** An address with placeholders (`__ID__`, `__LOCATION__`, `__CONTENT__`) filled. */
export function fill(template: string, values: Readonly<Record<string, number | string>>): string {
    return Object.entries(values).reduce((out, [name, value]) => out.split(`__${name.toUpperCase()}__`).join(String(value)), template);
}

/** The width of the tree is kept in a cookie, between two limits, like the width of the native tree. */
export const WIDTH_COOKIE = 'masilia_taxonomy_tree_width';
export const MIN_WIDTH = 220;
export const MAX_WIDTH = 640;

export function clampWidth(width: number): number {
    return Math.min(MAX_WIDTH, Math.max(MIN_WIDTH, Math.round(width)));
}

export function widthFromCookie(cookies: string): number | null {
    const match = new RegExp(`(?:^|;\\s*)${WIDTH_COOKIE}=(\\d+)`).exec(cookies);

    return match === null ? null : clampWidth(Number(match[1]));
}

/** Where the folded state of the panel is kept (the native tree keeps its own state; this one is the taxonomy panel's). */
export const COLLAPSED_KEY = 'masilia-taxonomy-tree-collapsed';

/** Whether the panel was left folded: the stored value is '1'. Anything else (nothing, a failed read) is unfolded. */
export function collapsedFromStorage(stored: string | null | undefined): boolean {
    return stored === '1';
}

/** What Ibexa's own helper gives for a content type: the URL of its icon in the sprite, or null when the type is unknown. */
export type IconUrlLookup = (identifier: string) => string | null | undefined;

/**
 * The name of the icon of a content type, as the native tree draws it: the one of the type (the part of its icon address after `#`), or the
 * one of the fallback (a folder, a file) when Ibexa's helper is not there or does not know the type.
 */
export function typeIconName(identifier: string, fallback: string, lookup?: IconUrlLookup): string {
    const find = lookup ?? ((id: string) => (globalThis as { ibexa?: { helpers?: { contentType?: { getContentTypeIconUrl?: IconUrlLookup } } } }).ibexa?.helpers?.contentType?.getContentTypeIconUrl?.(id));
    const url = find(identifier);
    const name = typeof url === 'string' ? url.split('#')[1] : undefined;

    return name !== undefined && name !== '' ? name : fallback;
}
