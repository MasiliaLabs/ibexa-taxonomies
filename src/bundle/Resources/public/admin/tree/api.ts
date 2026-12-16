import { request } from '@masilia-admin-kit/lib';
import type { ApiResult, Fetcher } from '@masilia-admin-kit/lib';
import type { BulkResult, ChildrenData, NodeDto, RootData, SubtreeData } from './types';
import type { MoveRequest } from './treeModel';

export type { ApiResult };

function query(values: Record<string, string | undefined>): string {
    const params = new URLSearchParams();
    for (const [name, value] of Object.entries(values)) {
        if (value !== undefined && value !== '') {
            params.set(name, value);
        }
    }
    const text = params.toString();

    return text === '' ? '' : `?${text}`;
}

/**
 * The calls of the tree: one function for each thing it asks of the server. `base` is the address of the tree API (no trailing slash).
 * `scope` is the site of a taxonomy that has entries per site (the one of the content being edited): it limits the tree, the search, the
 * suggestions and the entries made to that site; empty, the server uses the site of the siteaccess.
 */
export function createApi(fetcher: Fetcher, failed: string, base: string, scope = '') {
    const withScope = <T extends object>(payload: T): T => (scope === '' ? payload : { ...payload, scope });

    return {
        root: (taxonomy: string, language: string) => request<RootData>(fetcher, 'GET', `${base}/root/${taxonomy}${query({ language, scope })}`, undefined, failed),
        children: (id: number, language: string) => request<ChildrenData>(fetcher, 'GET', `${base}/children/${id}${query({ language })}`, undefined, failed),
        /** The levels that open the way to the entries */
        subtree: (taxonomy: string, ids: readonly number[], language: string) => request<SubtreeData>(
            fetcher,
            'GET',
            `${base}/subtree/${taxonomy}?${[...ids.map((id) => `ids[]=${id}`), ...(language === '' ? [] : [`language=${encodeURIComponent(language)}`]), ...(scope === '' ? [] : [`scope=${encodeURIComponent(scope)}`])].join('&')}`,
            undefined,
            failed,
        ),
        search: (taxonomy: string, text: string, language: string) => request<{ results: NodeDto[] }>(fetcher, 'GET', `${base}/search/${taxonomy}${query({ query: text, language, scope })}`, undefined, failed),
        /** A new entry from the field of the content form (`url` is the create route of the taxonomy) */
        create: (url: string, payload: { identifier: string; names: Record<string, string>; mainLanguage?: string; parentId: number | null }) => request<{ id: number; names: Record<string, string> }>(fetcher, 'POST', url, withScope(payload), failed),
        /** The entries nearest in meaning to a text (`url` is the suggest route of the taxonomy); answers 503 when the suggestions are not set up */
        suggest: (url: string, payload: { text: string; exclude: readonly number[]; rootEntryId: number }) => request<{ suggestions: NodeDto[] }>(fetcher, 'POST', url, withScope(payload), failed),
        move: (taxonomy: string, payload: MoveRequest) => request<BulkResult>(fetcher, 'POST', `${base}/${taxonomy}/move`, payload, failed),
        remove: (taxonomy: string, ids: readonly number[]) => request<BulkResult>(fetcher, 'POST', `${base}/${taxonomy}/delete`, { ids }, failed),
    };
}

export type Api = ReturnType<typeof createApi>;
export type { Fetcher };
