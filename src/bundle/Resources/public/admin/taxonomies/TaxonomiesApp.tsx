import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { DndContext, PointerSensor, useSensor, useSensors } from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';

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
import { AssignDialog } from './AssignDialog';
import { createApi } from './api';
import { EntryName, RootDrop } from './DragRows';
import type { Api } from './api';
import { ContentsDialog } from './ContentsDialog';
import { t } from './messages';
import { MoveDialog } from './MoveDialog';
import { canMoveTo, entryOfDrag, nameOf, placeOfDrop, subtreeIds, visibleEntries } from './rows';
import { editAddress, newAddress } from './rows';
import type { EntryDto, TaxonomyData } from './types';

type Dialogs =
    | { kind: 'none' }
    | { kind: 'move'; entry: EntryDto }
    | { kind: 'delete'; entry: EntryDto }
    | { kind: 'contents'; entry: EntryDto }
    | { kind: 'assign'; entry: EntryDto };

interface TaxonomiesAppProps {
    /** The address of the `taxonomy/{name}` route of the API, as the page's siteaccess builds it */
    dataUrl: string;
    /** The configuration of the admin's content picker, for the dialog that gives an entry to contents */
    udw: Record<string, unknown>;
}

/** The page of a taxonomy: its entries as an indented tree, with what edits, moves and deletes them. */
export function TaxonomiesApp({ dataUrl, udw }: TaxonomiesAppProps): React.ReactElement {
    const api: Api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), dataUrl), [dataUrl]);
    const [data, setData] = useState<TaxonomyData | null>(null);
    const [failed, setFailed] = useState(false);
    const [query, setQuery] = useState('');
    const [dialog, setDialog] = useState<Dialogs>({ kind: 'none' });
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [dragging, setDragging] = useState<number | null>(null);
    // A click on the handle must not start a drag: it takes a few pixels of movement.
    const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 6 } }));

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
                <EntryName
                    id={entry.id}
                    name={nameOf(entry, language)}
                    level={entry.level}
                    // A search hides entries: moving in a partial tree would be confusing, so the handles wait for the whole tree.
                    draggable={data.canManage && query.trim() === ''}
                    accepting={dragging !== null && canMoveTo(data.entries, dragging, entry.id)}
                />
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
        ...(data.canManage || data.canAssign ? [{
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (entry: EntryDto) => {
                const name = nameOf(entry, language);

                return (
                    <>
                        {data.canAssign ? <IconButton icon="assign-tag" label={t('action.assign', { name })} onClick={() => setDialog({ kind: 'assign', entry })} /> : null}
                        {data.canManage ? (
                            <>
                                <IconButton icon="create" label={t('action.add_child', { name })} onClick={() => window.location.assign(newAddress(data.newUrl, entry.id))} />
                                {entry.contentId !== null ? <IconButton icon="edit" label={t('action.edit', { name })} onClick={() => window.location.assign(editAddress(data.editUrl, entry.id))} /> : null}
                                <IconButton icon="move" label={t('action.move', { name })} onClick={() => setDialog({ kind: 'move', entry })} />
                                <IconButton icon="trash" label={t('action.delete', { name })} onClick={() => setDialog({ kind: 'delete', entry })} />
                            </>
                        ) : null}
                    </>
                );
            },
        }] : []),
    ];

    const onDragEnd = (event: DragEndEvent): void => {
        setDragging(null);
        const moving = entryOfDrag(event.active.id);
        const place = event.over === null ? undefined : placeOfDrop(event.over.id);
        if (moving === null || place === undefined || !canMoveTo(data.entries, moving, place)) {
            return;
        }
        const moved = data.entries.find((entry) => entry.id === moving);
        void run(() => api.move(moving, place), t('flash.moved', { name: moved === undefined ? '' : nameOf(moved, language) }));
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
                actions={data.canManage ? <Button type="primary" size="small" onClick={() => window.location.assign(newAddress(data.newUrl, null))}>{t('action.add')}</Button> : undefined}
            />
            <DndContext
                sensors={sensors}
                onDragStart={(event) => setDragging(entryOfDrag(event.active.id))}
                onDragCancel={() => setDragging(null)}
                onDragEnd={onDragEnd}
            >
                {dragging !== null && canMoveTo(data.entries, dragging, null) ? <RootDrop /> : null}
                <DataTable
                    columns={columns}
                    rows={rows}
                    label={data.label}
                    rowKey={(entry) => String(entry.id)}
                    empty={{ info: data.entries.length === 0 ? t('list.empty') : t('list.none_found') }}
                />
            </DndContext>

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
            {dialog.kind === 'assign' ? <AssignDialog api={api} data={data} entryId={dialog.entry.id} name={nameOf(dialog.entry, language)} udw={udw} onChanged={() => void reload()} onClose={close} /> : null}
            {dialog.kind === 'contents' ? <ContentsDialog api={api} entry={dialog.entry} name={nameOf(dialog.entry, language)} onClose={close} /> : null}
        </AdminProviders>
    );
}
