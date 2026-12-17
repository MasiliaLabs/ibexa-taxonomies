import React, { useEffect, useMemo, useState } from 'react';
import { useTree } from '@headless-tree/react';

import { Muted, RowCheckbox, RowRadio, SearchInput, Spinner } from '@masilia-admin-kit';
import { Tag } from '@masilia-admin-kit/ids';

import type { Api } from './api';
import { ASYNC_FEATURES, RowControls, RowIcon, scrollToItem, TreeRowShell, TreeShell, TREE_INDENT } from './TreeShell';
import { ROOT, searchTerm, typeIconName } from './treeModel';
import { isNode, useEntries } from './useEntries';
import type { Item, Seed } from './useEntries';
import { t } from './messages';
import type { NodeDto } from './types';

export interface PickerTreeProps {
    api: Api;
    taxonomy: string;
    language: string;
    /** A single choice (radio) or several (checkboxes) */
    mode: 'single' | 'multiple';
    /** The ids chosen */
    chosen: readonly number[];
    /** An entry that cannot be chosen (greyed; it can still be opened to reach what is below it) */
    isDisabled?: (node: NodeDto) => boolean;
    /** The content type of the entries, for their icon (absent: the icon of a file) */
    entryType?: string;
    /** The tree starts at this entry (the branch a field is limited to); 0: the whole taxonomy */
    rootEntryId?: number;
    /** A row above the tree that stands for the top level (to move an entry there): its label */
    topLabel?: string;
    /** The top level row is the choice */
    topChosen?: boolean;
    onChoose: (node: NodeDto | null) => void;
}

/** The first node with this id among the levels the server sent. */
function findNode(levels: Record<string, NodeDto[]>, id: number): NodeDto | null {
    for (const list of Object.values(levels)) {
        const found = list.find((node) => node.id === id);
        if (found !== undefined) {
            return found;
        }
    }

    return null;
}

/** Loads what the tree starts with (the top level, or the branch), then draws it. */
export function PickerTree(props: PickerTreeProps): React.ReactElement {
    const { api, taxonomy, language, rootEntryId = 0 } = props;
    const [seed, setSeed] = useState<Seed | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        let cancelled = false;
        setSeed(null);
        void (async () => {
            if (rootEntryId > 0) {
                const result = await api.subtree(taxonomy, [rootEntryId], language);
                if (cancelled) {
                    return;
                }
                const node = result.ok ? findNode(result.data.levels, rootEntryId) : null;
                if (node === null) {
                    setFailed(true);

                    return;
                }
                setSeed({ root: { folder: null, nodes: [node], canManage: false, deleteLimit: 0, sites: [] }, levels: { [ROOT]: [node] } });

                return;
            }
            const result = await api.root(taxonomy, language);
            if (cancelled) {
                return;
            }
            if (!result.ok) {
                setFailed(true);

                return;
            }
            setSeed({ root: result.data, levels: { [ROOT]: result.data.nodes } });
        })();

        return () => {
            cancelled = true;
        };
    }, [api, taxonomy, language, rootEntryId]);

    if (failed) {
        return <p role="alert">{t('tree.load_failed')}</p>;
    }
    if (seed === null) {
        return <p role="status"><Muted><Spinner label={t('tree.loading')} /> {t('tree.loading')}</Muted></p>;
    }

    return <PickerTreeBody {...props} seed={seed} />;
}

function PickerTreeBody({ api, taxonomy, language, mode, chosen, isDisabled, topLabel, topChosen = false, entryType, onChoose, seed }: PickerTreeProps & { seed: Seed }): React.ReactElement {
    const entries = useEntries(api, taxonomy, language, seed);
    const [text, setText] = useState('');
    const [results, setResults] = useState<NodeDto[] | null>(null);
    const term = searchTerm(text);

    useEffect(() => {
        if (term === null) {
            setResults(null);

            return undefined;
        }
        let cancelled = false;
        const timer = window.setTimeout(() => {
            void api.search(taxonomy, term, language).then((result) => {
                if (!cancelled) {
                    setResults(result.ok ? result.data.results : []);
                }
            });
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [api, taxonomy, term, language]);

    const tree = useTree<Item>({
        rootItemId: ROOT,
        getItemName: (item) => {
            const data = item.getItemData();

            return isNode(data) ? data.name : '';
        },
        isItemFolder: () => true,
        indent: TREE_INDENT,
        scrollToItem,
        dataLoader: { getItem: entries.getItem, getChildren: entries.getChildren },
        // The row shell reads the drag and selection state: the features are there, and nothing is dragged or dropped on this tree.
        canDrag: () => false,
        canDrop: () => false,
        canReorder: false,
        features: ASYNC_FEATURES,
    });

    const entryIcon = typeIconName(entryType ?? '', 'file');
    const isChosen = (node: NodeDto): boolean => chosen.includes(node.id);
    const choose = (node: NodeDto): void => {
        if (isDisabled?.(node) !== true) {
            onChoose(node);
        }
    };

    const control = (node: NodeDto): React.ReactElement => (
        mode === 'single'
            ? <RowRadio className="masilia-picker__control" checked={isChosen(node)} disabled={isDisabled?.(node) === true} label={t('picker.select')} onChange={() => choose(node)} />
            : <RowCheckbox className="masilia-picker__control" checked={isChosen(node)} disabled={isDisabled?.(node) === true} label={t('picker.select')} onChange={() => choose(node)} />
    );

    return (
        <div className="masilia-picker">
            <div className="masilia-picker__search"><SearchInput value={text} onChange={setText} placeholder={t('tree.search')} clearLabel={t('tree.search.clear')} /></div>
            {results !== null ? (
                results.length === 0 ? <p><Muted>{t('tree.search.none')}</Muted></p> : (
                    <ul className="masilia-picker__results">
                        {results.map((node) => (
                            <li key={node.id} className="masilia-taxonomy-row masilia-taxonomy-row--flat">
                                {control(node)}
                                <RowIcon name={entryIcon} />
                                <span className="masilia-taxonomy-item__name">{node.name}</span>
                                {(node.path ?? []).length > 0 ? <Muted>{(node.path ?? []).join(' › ')}</Muted> : null}
                                {node.hidden ? <Tag type="warning" size="small">{t('tree.hidden')}</Tag> : null}
                            </li>
                        ))}
                    </ul>
                )
            ) : (
                <>
                    {topLabel !== undefined ? (
                        <div className="masilia-taxonomy-row masilia-taxonomy-row--flat">
                            <RowRadio className="masilia-picker__control" checked={topChosen} label={topLabel} onChange={() => onChoose(null)} />
                            <span className="masilia-taxonomy-item__name">{topLabel}</span>
                        </div>
                    ) : null}
                    <TreeShell tree={tree} label={t('tree.title')} footer={seed.root.nodes.length === 0 ? <p><Muted>{t('tree.empty')}</Muted></p> : null}>
                        {tree.getItems().map((item) => {
                            const node = item.getItemData();
                            if (!isNode(node)) {
                                return null;
                            }

                            return (
                                <TreeRowShell key={item.getId()} item={item} muted={isDisabled?.(node) === true || node.hidden} toggleOnClick={false}>
                                    {node.childCount > 0 ? (
                                        <button type="button" className="masilia-taxonomy-item__toggle" aria-expanded={item.isExpanded()} aria-label={item.isExpanded() ? t('ibexa.expander.label.collapse') : t('ibexa.expander.label.expand')} onClick={() => (item.isExpanded() ? item.collapse() : item.expand())} />
                                    ) : <span className="masilia-taxonomy-item__spacer" />}
                                    <RowControls>{control(node)}</RowControls>
                                    <RowIcon name={entryIcon} />
                                    <span className="masilia-taxonomy-item__name">{node.name}</span>
                                    {item.isLoading() ? <Spinner label={t('tree.loading')} /> : null}
                                    {node.hidden ? <Tag type="warning" size="small">{t('tree.hidden')}</Tag> : null}
                                </TreeRowShell>
                            );
                        })}
                    </TreeShell>
                </>
            )}
        </div>
    );
}
