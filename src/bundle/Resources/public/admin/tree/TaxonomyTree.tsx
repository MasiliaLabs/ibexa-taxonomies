import React, { useRef, useState } from 'react';
import { useTree } from '@headless-tree/react';

import { ConfirmDialog, Dialog, IconSvg, MoreMenu, Muted, PopupMenuItem, RowCheckbox, SearchInput, Spinner } from '@masilia-admin-kit';
import { buttonClassName, notify } from '@masilia-admin-kit/lib';
import { Button, Tag } from '@masilia-admin-kit/ids';

import type { Api, ApiResult } from './api';
import { PickerTree } from './PickerTree';
import { Portal } from './Portal';
import { ASYNC_FEATURES, dropTargetOf, RowControls, RowIcon, scrollToItem, TreeHeader, TreeRowShell, TreeShell, TREE_INDENT } from './TreeShell';
import { dropsIntoItself, fill, moveRequestFor, ROOT, searchTerm, typeIconName } from './treeModel';
import { isNode, useEntries } from './useEntries';
import type { Item, Seed } from './useEntries';
import { t } from './messages';
import type { BulkResult, NodeDto, TreeConfig } from './types';

interface TaxonomyTreeProps {
    api: Api;
    config: TreeConfig;
    seed: Seed;
    language: string;
    /** The items to open at the start (the ways to the entry of the page) */
    expanded: readonly string[];
    /** The site the tree shows ('' for a taxonomy without sites): its label names the root row */
    scope: string;
    /** What goes under the search: the switches of language and site */
    controls?: React.ReactNode;
    /** Folds the panel (the button of the head) */
    onCollapse: () => void;
}

type Dialogue = { kind: 'move' | 'delete'; nodes: NodeDto[] } | null;

const viewHref = (config: TreeConfig, node: NodeDto): string => fill(config.viewUrl, { content: node.id, location: node.locationId ?? 0 });
const createHref = (config: TreeConfig, locationId: number, language: string): string => fill(config.createUrl, { location: locationId, language });

/**
 * The tree of a taxonomy: its entries one level at a time (a level is fetched when it is opened), dragged to move (into an entry, or between
 * two to order them; the keyboard drags too), checked for a bulk move or delete, searched, with the names in a language of the admin.
 * Everything it changes goes through the tree API, which applies the permissions and sends the events of the taxonomy service.
 */
export function TaxonomyTree({ api, config, seed, language, expanded, scope, controls = null, onCollapse }: TaxonomyTreeProps): React.ReactElement {
    const entries = useEntries(api, config.taxonomy, language, seed);
    const canManage = seed.root.canManage;
    const [busy, setBusy] = useState(false);
    const [dialogue, setDialogue] = useState<Dialogue>(null);
    const [text, setText] = useState('');
    const [results, setResults] = useState<NodeDto[] | null>(null);
    const term = searchTerm(text);
    const searchToken = useRef(0);

    const parentMap = (): Map<number, number | null> => {
        const map = new Map<number, number | null>();
        for (const item of entries.nodes.current.values()) {
            if (isNode(item)) {
                map.set(item.id, item.parentId);
            }
        }

        return map;
    };

    const search = (value: string): void => {
        setText(value);
        const wanted = searchTerm(value);
        const token = ++searchToken.current;
        if (wanted === null) {
            setResults(null);

            return;
        }
        window.setTimeout(() => {
            if (token !== searchToken.current) {
                return;
            }
            void api.search(config.taxonomy, wanted, language).then((result) => {
                if (token === searchToken.current) {
                    setResults(result.ok ? result.data.results : []);
                }
            });
        }, 250);
    };

    const tree = useTree<Item>({
        rootItemId: ROOT,
        getItemName: (item) => {
            const data = item.getItemData();

            return isNode(data) ? data.name : '';
        },
        // Any entry can receive another under it, so each is a folder; the toggle is drawn only for the ones that have children.
        isItemFolder: () => true,
        indent: TREE_INDENT,
        scrollToItem,
        canReorder: true,
        canDrag: (items) => canManage && !busy && items.every((item) => isNode(item.getItemData())),
        canDrop: (items, target) => !dropsIntoItself(items.map((item) => Number(item.getId())), target.item.getId(), parentMap()),
        onDrop: async (items, target) => {
            const request = moveRequestFor(items.map((item) => Number(item.getId())), dropTargetOf(target), entries.childrenOf);
            await run(() => api.move(config.taxonomy, request), 'flash.moved');
        },
        dataLoader: { getItem: entries.getItem, getChildren: entries.getChildren },
        initialState: { expandedItems: [...expanded] },
        features: ASYNC_FEATURES,
    });

    /** After a write any level may have changed: what was fetched is forgotten and the open levels are asked again. */
    const refresh = async (): Promise<void> => {
        const known = [...entries.nodes.current.keys()];
        const open = [ROOT, ...(tree.getState().expandedItems ?? [])];
        entries.forget();
        // The open levels are fetched first, so that the nodes the tree re-reads are the new ones.
        await Promise.all(open.map((id) => entries.getChildren(id)));
        for (const id of known) {
            tree.getItemInstance(id).invalidateItemData();
        }
        await Promise.all(open.map((id) => tree.getItemInstance(id).invalidateChildrenIds()));
    };

    const run = async (call: () => Promise<ApiResult<BulkResult>>, doneKey: string): Promise<void> => {
        setBusy(true);
        const result = await call();
        if (!result.ok) {
            notify('error', result.message);
        } else {
            const skipped = Object.values(result.data.skipped);
            if (result.data.done.length > 0) {
                notify('success', t(doneKey, { count: result.data.done.length }));
            }
            if (skipped.length > 0) {
                notify('warning', t('flash.skipped', { count: skipped.length, reasons: [...new Set(skipped)].join(' ') }));
            }
            tree.setSelectedItems([]);
        }
        await refresh();
        setBusy(false);
    };

    const selected = tree.getSelectedItems().map((item) => item.getItemData()).filter(isNode);
    const items = tree.getItems();
    const everyone = items.filter((item) => isNode(item.getItemData()));

    const actions = (node: NodeDto): React.ReactElement => (
        <MoreMenu label={t('tree.more', { name: node.name })}>
            <PopupMenuItem href={viewHref(config, node)} icon="view">{t('tree.open', { name: node.name })}</PopupMenuItem>
            {canManage && node.locationId !== null ? <PopupMenuItem href={`${viewHref(config, node)}#masilia-edit`} icon="edit">{t('action.edit')}</PopupMenuItem> : null}
            {canManage && node.locationId !== null ? <PopupMenuItem href={createHref(config, node.locationId, language)} icon="create">{t('action.add_child')}</PopupMenuItem> : null}
            {canManage ? <PopupMenuItem onClick={() => setDialogue({ kind: 'move', nodes: [node] })} icon="move">{t('action.move')}</PopupMenuItem> : null}
            {canManage ? <PopupMenuItem onClick={() => setDialogue({ kind: 'delete', nodes: [node] })} icon="trash">{t('action.delete')}</PopupMenuItem> : null}
        </MoreMenu>
    );

    const allSelected = everyone.length > 0 && selected.length === everyone.length;
    const options = (
        <MoreMenu label={t('tree.options')}>
            {canManage && seed.root.folder !== null ? <PopupMenuItem href={createHref(config, seed.root.folder.locationId, language)} icon="create">{t('action.add')}</PopupMenuItem> : null}
            {canManage ? <PopupMenuItem onClick={() => tree.setSelectedItems(allSelected ? [] : everyone.map((item) => item.getId()))}>{allSelected ? t('tree.unselect_all') : t('tree.select_all')}</PopupMenuItem> : null}
            <PopupMenuItem onClick={() => items.forEach((item) => item.isExpanded() && item.collapse())}>{t('tree.collapse_all')}</PopupMenuItem>
        </MoreMenu>
    );
    const entryIcon = typeIconName(config.contentType, 'file');
    const rootIcon = typeIconName('folder', 'folder');
    const rootLabel = seed.root.sites.find((site) => site.scope === scope)?.label ?? config.label;
    const rootCurrent = config.current === 0 && (config.scope ?? '') === scope;

    return (
        <div className={`masilia-taxonomy-tree${selected.length > 0 ? ' masilia-taxonomy-tree--selecting' : ''}`} aria-busy={busy}>
            <TreeHeader label={config.label} collapsed={false} onToggle={onCollapse} collapseLabel={t('tree.panel.collapse')} expandLabel={t('tree.panel.expand')} menu={options} />
            <div className="masilia-taxonomy-tree__tools">
                <SearchInput value={text} onChange={search} placeholder={t('tree.search')} clearLabel={t('tree.search.clear')} />
                {controls}
            </div>

            {selected.length > 0 ? (
                <div className="masilia-taxonomy-tree__bulk" role="toolbar">
                    <span>{t('tree.count', { count: selected.length })}</span>
                    <Button type="secondary" size="small" disabled={busy} onClick={() => setDialogue({ kind: 'move', nodes: selected })}>{t('action.move')}</Button>
                    <Button type="secondary" size="small" disabled={busy} onClick={() => setDialogue({ kind: 'delete', nodes: selected })}>{t('action.delete')}</Button>
                    <Button type="tertiary" size="small" onClick={() => tree.setSelectedItems([])}>{t('tree.unselect_all')}</Button>
                </div>
            ) : null}

            {results !== null ? (
                results.length === 0 ? <p><Muted>{t('tree.search.none')}</Muted></p> : (
                    <ul className="masilia-taxonomy-tree__results">
                        {results.map((node) => (
                            <li key={node.id} className="masilia-taxonomy-row masilia-taxonomy-row--flat">
                                <RowIcon name={entryIcon} />
                                <a className="masilia-taxonomy-item__name" href={viewHref(config, node)}>{node.name}</a>
                                {(node.path ?? []).length > 0 ? <Muted>{(node.path ?? []).join(' › ')}</Muted> : null}
                                {node.hidden ? <Tag type="warning" size="small">{t('tree.hidden')}</Tag> : null}
                            </li>
                        ))}
                    </ul>
                )
            ) : (
                <>
                {seed.root.folder !== null ? (
                    <div className={`masilia-taxonomy-row masilia-taxonomy-row--flat masilia-taxonomy-row--root${rootCurrent ? ' masilia-taxonomy-row--selected' : ''}`}>
                        <span className="masilia-taxonomy-item__spacer" />
                        <RowIcon name={rootIcon} />
                        <a className="masilia-taxonomy-item__name" href={fill(config.viewUrl, { content: seed.root.folder.contentId, location: seed.root.folder.locationId })} aria-current={rootCurrent ? 'page' : undefined}>{rootLabel}</a>
                    </div>
                ) : null}
                <TreeShell tree={tree} label={config.label} className={seed.root.folder !== null ? 'masilia-taxonomy-treebox--under-root' : undefined} footer={seed.root.nodes.length === 0 ? <p><Muted>{t('tree.empty')}</Muted></p> : null}>
                    {items.map((item) => {
                        const node = item.getItemData();
                        if (!isNode(node)) {
                            return null;
                        }

                        return (
                            <TreeRowShell key={item.getId()} item={item} muted={node.hidden} selected={node.id === config.current} toggleOnClick={false}>
                                {canManage ? <span className="masilia-taxonomy-item__handle" role="img" aria-label={t('tree.drag', { name: node.name })}><IconSvg name="drag" size="small" /></span> : <span className="masilia-taxonomy-item__spacer" />}
                                {node.childCount > 0 ? (
                                    <button type="button" className="masilia-taxonomy-item__toggle" aria-expanded={item.isExpanded()} aria-label={item.isExpanded() ? t('ibexa.expander.label.collapse') : t('ibexa.expander.label.expand')} onClick={() => (item.isExpanded() ? item.collapse() : item.expand())} />
                                ) : <span className="masilia-taxonomy-item__spacer" />}
                                {canManage ? (
                                    <RowControls>
                                        <RowCheckbox className="masilia-taxonomy-item__check" checked={item.isSelected()} label={t('tree.select', { name: node.name })} onChange={() => item.toggleSelect()} />
                                    </RowControls>
                                ) : null}
                                <RowIcon name={entryIcon} />
                                <a className="masilia-taxonomy-item__name" href={viewHref(config, node)} aria-current={node.id === config.current ? 'page' : undefined}>{node.name}</a>
                                {item.isLoading() ? <Spinner label={t('tree.loading')} /> : null}
                                <span className="masilia-taxonomy-item__badges">
                                    {node.hidden ? <Tag type="warning" size="small">{t('tree.hidden')}</Tag> : null}
                                </span>
                                <RowControls>
                                    {canManage && node.locationId !== null ? <a className={buttonClassName('ghost', { noText: true, size: 'small', extra: 'masilia-taxonomy-item__add' })} href={createHref(config, node.locationId, language)} title={t('action.add_child')} aria-label={t('action.add_child')}><IconSvg name="create" size="tiny" /></a> : null}
                                    {actions(node)}
                                </RowControls>
                            </TreeRowShell>
                        );
                    })}
                </TreeShell>
                </>
            )}

            {dialogue?.kind === 'delete' ? (
                <Portal><ConfirmDialog
                    title={dialogue.nodes.length === 1 ? t('delete.title_one', { name: dialogue.nodes[0].name }) : t('delete.title', { count: dialogue.nodes.length })}
                    confirmLabel={t('action.confirm_delete')}
                    cancelLabel={t('action.cancel')}
                    danger
                    busy={busy}
                    onCancel={() => setDialogue(null)}
                    onConfirm={() => {
                        const ids = dialogue.nodes.map((node) => node.id);
                        setDialogue(null);
                        void run(() => api.remove(config.taxonomy, ids), 'flash.deleted');
                    }}
                >
                    {t('delete.text', { limit: seed.root.deleteLimit })}
                </ConfirmDialog></Portal>
            ) : null}

            {dialogue?.kind === 'move' ? (
                <Portal><MoveDialog
                    api={api}
                    config={config}
                    language={language}
                    nodes={dialogue.nodes}
                    onCancel={() => setDialogue(null)}
                    onMove={(parentId) => {
                        const ids = dialogue.nodes.map((node) => node.id);
                        setDialogue(null);
                        void run(() => api.move(config.taxonomy, { ids, parentId }), 'flash.moved');
                    }}
                /></Portal>
            ) : null}
        </div>
    );
}

interface MoveDialogProps {
    api: Api;
    config: TreeConfig;
    language: string;
    nodes: NodeDto[];
    onCancel: () => void;
    onMove: (parentId: number | null) => void;
}

/** Asks where entries go: a tree to pick the entry they go under, or the top level. */
function MoveDialog({ api, config, language, nodes, onCancel, onMove }: MoveDialogProps): React.ReactElement {
    const [target, setTarget] = useState<NodeDto | null | undefined>(undefined);
    const moving = nodes.map((node) => node.id);

    return (
        <Dialog
            title={nodes.length === 1 ? t('move.title_one', { name: nodes[0].name }) : t('move.title', { count: nodes.length })}
            variant="center"
            onClose={onCancel}
            footer={(
                <>
                    <Button type="tertiary" onClick={onCancel}>{t('action.cancel')}</Button>
                    <Button type="primary" disabled={target === undefined} onClick={() => onMove(target?.id ?? null)}>{t('action.confirm_move')}</Button>
                </>
            )}
        >
            <div className="masilia-taxonomy-picker">
            <p><Muted>{t('move.hint')}</Muted></p>
            <PickerTree
                api={api}
                taxonomy={config.taxonomy}
                language={language}
                entryType={config.contentType}
                mode="single"
                chosen={target === undefined || target === null ? [] : [target.id]}
                topChosen={target === null}
                isDisabled={(node) => moving.includes(node.id)}
                topLabel={t('move.top')}
                onChoose={(node) => setTarget(node)}
            />
            </div>
        </Dialog>
    );
}
