import React, { useCallback, useEffect, useMemo, useState } from 'react';

import { AdminProviders } from '@masilia-admin-kit/AdminProviders';
import { Alert } from '@masilia-admin-kit/Alert';
import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { FilterCard } from '@masilia-admin-kit/FilterCard';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { Muted } from '@masilia-admin-kit/Layout';
import { notify } from '@masilia-admin-kit/notify';
import { Notice } from '@masilia-admin-kit/Notice';
import { SearchInput } from '@masilia-admin-kit/SearchInput';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { DataTable, TableHeader } from '@masilia-admin-kit/Table';
import type { Column } from '@masilia-admin-kit/Table';
import { Button } from '@masilia-admin-kit/ids';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { createApi } from './api';
import type { Api } from './api';
import { ContentsDialog } from './ContentsDialog';
import { EntryDialog } from './EntryDialog';
import { t } from './messages';
import { MoveDialog } from './MoveDialog';
import { nameOf, subtreeIds, visibleEntries } from './rows';
import type { EntryDto, EntryInput, TaxonomyData } from './types';

type Dialogs =
    | { kind: 'none' }
    | { kind: 'create'; parentId: number | null }
    | { kind: 'edit'; entry: EntryDto }
    | { kind: 'move'; entry: EntryDto }
    | { kind: 'delete'; entry: EntryDto }
    | { kind: 'contents'; entry: EntryDto };

interface TaxonomiesAppProps {
    /** The address of the `taxonomy/{name}` route of the API, as the page's siteaccess builds it */
    dataUrl: string;
}

/** The page of a taxonomy: its entries as an indented tree, with what edits, moves and deletes them. */
export function TaxonomiesApp({ dataUrl }: TaxonomiesAppProps): React.ReactElement {
    const api: Api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), dataUrl), [dataUrl]);
    const [data, setData] = useState<TaxonomyData | null>(null);
    const [failed, setFailed] = useState(false);
    const [query, setQuery] = useState('');
    const [dialog, setDialog] = useState<Dialogs>({ kind: 'none' });
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);
    const [problems, setProblems] = useState<FieldProblem[]>([]);

    const reload = useCallback(async (): Promise<void> => {
        const result = await api.data();
        if (result.ok) {
            setData(result.data);
            setFailed(false);
        } else {
            setFailed(true);
        }
    }, [api]);

    useEffect(() => {
        void reload();
    }, [reload]);

    const close = (): void => {
        setDialog({ kind: 'none' });
        setError(undefined);
        setProblems([]);
        setSaving(false);
    };

    // Every write ends the same way: the server is asked again, because a change can reorder the tree and change the counts.
    const run = async (call: () => Promise<{ ok: true } | { ok: false; message: string; problems: FieldProblem[] }>, flash: string): Promise<void> => {
        setSaving(true);
        const result = await call();
        setSaving(false);
        if (result.ok) {
            await reload();
            notify('success', flash);
            close();
        } else {
            setError(result.message);
            setProblems(result.problems);
        }
    };

    if (data === null) {
        return (
            <AdminProviders t={t} className="masilia-taxonomies-react">
                {failed ? <Alert type="error" title={t('ui.load_failed')} /> : <p role="status"><Muted><Spinner label={t('ui.loading')} /> {t('ui.loading')}</Muted></p>}
            </AdminProviders>
        );
    }

    const language = data.mainLanguage;
    const rows = visibleEntries(data.entries, query, language);

    const columns: Column<EntryDto>[] = [
        {
            key: 'name',
            header: t('column.name'),
            render: (entry) => (
                <span style={{ paddingInlineStart: `${(entry.level - 1) * 1.5}rem` }}>
                    {entry.level > 1 ? '↳ ' : ''}<strong>{nameOf(entry, language)}</strong>
                </span>
            ),
        },
        { key: 'identifier', header: t('column.identifier'), render: (entry) => <code>{entry.identifier}</code> },
        {
            key: 'usages',
            header: t('column.usages'),
            render: (entry) => (entry.usages > 0
                ? <button type="button" className="ibexa-btn ibexa-btn--ghost ibexa-btn--no-text-wrap" title={t('action.contents', { name: nameOf(entry, language) })} onClick={() => setDialog({ kind: 'contents', entry })}>{t('usages.count', { count: entry.usages })}</button>
                : <Muted>—</Muted>),
        },
        ...(data.canManage ? [{
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (entry: EntryDto) => {
                const name = nameOf(entry, language);

                return (
                    <>
                        <IconButton icon="create" label={t('action.add_child', { name })} onClick={() => setDialog({ kind: 'create', parentId: entry.id })} />
                        <IconButton icon="edit" label={t('action.edit', { name })} onClick={() => setDialog({ kind: 'edit', entry })} />
                        <IconButton icon="move" label={t('action.move', { name })} onClick={() => setDialog({ kind: 'move', entry })} />
                        <IconButton icon="trash" label={t('action.delete', { name })} onClick={() => setDialog({ kind: 'delete', entry })} />
                    </>
                );
            },
        }] : []),
    ];

    const save = (input: EntryInput, entry: EntryDto | null): void => {
        const name = input.names[input.mainLanguage] ?? input.identifier;
        void run(
            () => (entry === null
                ? api.create(input)
                : api.update(entry.id, { identifier: input.identifier, names: input.names, icon: input.icon, color: input.color })),
            t(entry === null ? 'flash.created' : 'flash.updated', { name }),
        );
    };

    const deleting = dialog.kind === 'delete' ? dialog.entry : null;
    const below = deleting === null ? 0 : subtreeIds(data.entries, deleting.id).size - 1;

    return (
        <AdminProviders t={t} className="masilia-taxonomies-react">
            <Notice>{t('ui.intro')}</Notice>
            <FilterCard search={<SearchInput value={query} onChange={setQuery} placeholder={t('list.search')} clearLabel={t('list.search.clear')} />} />
            <TableHeader
                headline={data.label}
                count={rows.length}
                actions={data.canManage ? <Button type="primary" size="small" onClick={() => setDialog({ kind: 'create', parentId: null })}>{t('action.add')}</Button> : undefined}
            />
            <DataTable
                columns={columns}
                rows={rows}
                label={data.label}
                rowKey={(entry) => String(entry.id)}
                empty={{ info: data.entries.length === 0 ? t('list.empty') : t('list.none_found') }}
            />

            {dialog.kind === 'create' || dialog.kind === 'edit' ? (
                <EntryDialog
                    data={data}
                    entry={dialog.kind === 'edit' ? dialog.entry : null}
                    parentId={dialog.kind === 'create' ? dialog.parentId : null}
                    saving={saving}
                    error={error}
                    problems={problems}
                    onSave={(input) => save(input, dialog.kind === 'edit' ? dialog.entry : null)}
                    onClose={close}
                />
            ) : null}
            {dialog.kind === 'move' ? (
                <MoveDialog
                    data={data}
                    entry={dialog.entry}
                    saving={saving}
                    error={error}
                    onMove={(parentId) => void run(() => api.move(dialog.entry.id, parentId), t('flash.moved', { name: nameOf(dialog.entry, language) }))}
                    onClose={close}
                />
            ) : null}
            {deleting !== null ? (
                <ConfirmDialog
                    danger
                    busy={saving}
                    title={t('delete.title', { name: nameOf(deleting, language) })}
                    confirmLabel={t('delete.confirm')}
                    cancelLabel={t('action.cancel')}
                    onCancel={close}
                    onConfirm={() => void run(async () => {
                        const result = await api.remove(deleting.id);

                        return result.ok ? { ok: true } : result;
                    }, t('flash.deleted', { count: below + 1 }))}
                >
                    {below > 0 ? t('delete.text', { below }) : t('delete.text_none')}
                    {error !== undefined ? <Alert type="error" title={error} /> : null}
                </ConfirmDialog>
            ) : null}
            {dialog.kind === 'contents' ? <ContentsDialog api={api} entry={dialog.entry} name={nameOf(dialog.entry, language)} onClose={close} /> : null}
        </AdminProviders>
    );
}
