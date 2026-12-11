import { useMemo, useRef } from 'react';
import type { Api } from './api';
import { ROOT } from './treeModel';
import type { NodeDto, RootData } from './types';

/** An item of the tree: an entry, or the invisible root. */
export type Item = NodeDto | { root: true };
export const ROOT_ITEM: Item = { root: true };

export function isNode(item: Item | null | undefined): item is NodeDto {
    return item !== undefined && item !== null && 'identifier' in item;
}

export interface Seed {
    root: RootData;
    /** The levels already known (the way to the entry of the page), by parent id */
    levels: Record<string, NodeDto[]>;
}

/**
 * What the tree (and the picker) read: the entries by item id and the ids of the children of each, fetched when a level is first opened
 * (one request for a level), starting from what the page already fetched. The language is a part of what is fetched: a tree for another
 * language is a new loader.
 */
export function useEntries(api: Api, taxonomy: string, language: string, seed: Seed) {
    const nodes = useRef(new Map<string, Item>());
    const levels = useRef(new Map<string, string[]>());
    const failed = useRef(false);

    const store = (parent: string, list: readonly NodeDto[]): string[] => {
        const ids = list.map((node) => String(node.id));
        for (const node of list) {
            nodes.current.set(String(node.id), node);
        }
        levels.current.set(parent, ids);

        return ids;
    };

    useMemo(() => {
        nodes.current.clear();
        levels.current.clear();
        nodes.current.set(ROOT, ROOT_ITEM);
        store(ROOT, seed.levels[ROOT] ?? seed.root.nodes);
        for (const [parent, list] of Object.entries(seed.levels)) {
            if (parent !== ROOT) {
                store(parent, list);
            }
        }
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [seed, language]);

    const getChildren = async (id: string): Promise<string[]> => {
        const known = levels.current.get(id);
        if (known !== undefined) {
            return known;
        }
        const result = id === ROOT ? await api.root(taxonomy, language) : await api.children(Number(id), language);
        if (!result.ok) {
            failed.current = true;

            return [];
        }

        return store(id, result.data.nodes);
    };

    return {
        nodes,
        levels,
        failed,
        getItem: async (id: string): Promise<Item> => nodes.current.get(id) ?? ROOT_ITEM,
        getChildren,
        /** Forgets what was fetched, for the levels (all of them: after a write, any level may have changed) */
        forget: (): void => {
            for (const key of [...levels.current.keys()]) {
                if (key !== ROOT) {
                    levels.current.delete(key);
                }
            }
            levels.current.delete(ROOT);
        },
        childrenOf: (id: string): readonly string[] => levels.current.get(id) ?? [],
        taxonomy,
    };
}

export type Entries = ReturnType<typeof useEntries>;
