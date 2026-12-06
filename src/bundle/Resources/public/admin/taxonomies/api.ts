import { request } from '@masilia-admin-kit/http';
import type { ApiResult, Fetcher } from '@masilia-admin-kit/http';
import type { AssignResult, ContentsDto, EntryDto, EntryInput, TaxonomyData } from './types';

/** The base of the API of the page, from the address of its `taxonomy/{name}` route (the page knows its siteaccess prefix). */
export function apiBase(dataUrl: string): string {
    return dataUrl.replace(/\/taxonomy\/[^/]+$/, '');
}

/** The calls of the taxonomy page: one function for each thing it asks of the server. */
export function createApi(fetcher: Fetcher, failed: string, dataUrl: string) {
    const base = apiBase(dataUrl);

    return {
        data: () => request<TaxonomyData>(fetcher, 'GET', dataUrl, undefined, failed),
        create: (input: EntryInput) => request<EntryDto>(fetcher, 'POST', `${dataUrl}/entries`, input, failed),
        move: (id: number, parentId: number | null) => request<EntryDto>(fetcher, 'POST', `${base}/entries/${id}/move`, { parentId }, failed),
        remove: (id: number) => request<{ id: number; deleted: number }>(fetcher, 'DELETE', `${base}/entries/${id}`, undefined, failed),
        assign: (id: number, field: string, contentIds: number[], mode: 'add' | 'remove') => request<AssignResult>(fetcher, 'POST', `${base}/entries/${id}/assign`, { field, contentIds, mode }, failed),
        contents: (id: number) => request<ContentsDto>(fetcher, 'GET', `${base}/entries/${id}/contents`, undefined, failed),
    };
}

export type Api = ReturnType<typeof createApi>;
export type { ApiResult };
