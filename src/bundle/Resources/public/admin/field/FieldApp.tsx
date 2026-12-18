import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { AdminProviders, Dialog, DropdownField, InlineInput, Muted, Spinner } from '@masilia-admin-kit';
import { notify } from '@masilia-admin-kit/lib';
import { Button, Chip } from '@masilia-admin-kit/ids';

import { createApi } from '../tree/api';
import { t } from '../tree/messages';
import { PickerTree } from '../tree/PickerTree';
import { Portal } from '../tree/Portal';
import type { NodeDto, SiteOption } from '../tree/types';
import { gatherText } from './gatherText';
import { slugify } from '../js/slug.js';

/** What the Twig widget of the field gives the script (data-config). */
export interface FieldConfig {
    api: string;
    taxonomy: string;
    /** The content type of the entries, for their icon in the picker (empty: the icon of a file) */
    contentType?: string;
    rootEntryId: number;
    /** The site of the content, of a taxonomy that has entries per site; null: the one of the siteaccess */
    scope?: string | null;
    /** The sites of a content that has a location in several (empty or absent: one site): the picker can switch between them */
    sites?: SiteOption[];
    language: string | null;
    /** 0: no limit */
    maxEntries: number;
    multiple: boolean;
    disabled: boolean;
    /** The create route of the taxonomy; null when this editor may not add entries */
    createUrl: string | null;
    /** The suggest route and the field types whose text is read; null when the suggestions are off or not allowed */
    suggest: { url: string; fieldTypes: string[] } | null;
}

export interface Chosen {
    id: number;
    name: string;
}

/** The entries the form has chosen: the selected options of the hidden select (their labels carry the indent of the dropdown: "— "). */
export function chosenOf(select: HTMLSelectElement): Chosen[] {
    return [...select.selectedOptions]
        .filter((option) => option.value !== '')
        .map((option) => ({ id: Number(option.value), name: option.textContent.replace(/^(—\s)+/, '').trim() }));
}

/** Writes the choice into the select, which stays the value of the form, and tells the page it changed. */
export function writeSelect(select: HTMLSelectElement, entries: readonly Chosen[]): void {
    const wanted = new Set(entries.map((entry) => String(entry.id)));
    for (const entry of entries) {
        if ([...select.options].every((option) => option.value !== String(entry.id))) {
            const option = document.createElement('option');
            option.value = String(entry.id);
            option.textContent = entry.name;
            select.appendChild(option);
        }
    }
    for (const option of select.options) {
        option.selected = wanted.has(option.value) || (option.value === '' && wanted.size === 0);
    }
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

/** How long the chip of an entry that just arrived keeps its pop-in mark (ms). */
const FRESH_MS = 1200;

/** The language a new entry is named in: the one of the form, else the first of the admin's languages. */
function languageOf(config: FieldConfig): string {
    const admin = (window as unknown as { Ibexa?: { adminUiConfig?: { languages?: { priority?: string[] } } } }).Ibexa;

    return config.language ?? admin?.adminUiConfig?.languages?.priority?.[0] ?? 'eng-GB';
}

/**
 * The taxonomy field of a content form: the chosen entries as chips, a button that opens the tree of the taxonomy (search, branch limit,
 * several or one entry by `maxEntries`, hidden entries not chosen), and "Add an entry" for who may manage the taxonomy. The select it
 * stands in for keeps the value, so the validation and the submit of the form are Symfony's.
 */
export function FieldApp({ config, select }: { config: FieldConfig; select: HTMLSelectElement }): React.ReactElement {
    // A content in several sites may carry the entries of each: the picker (and what is created or suggested) follows the site chosen.
    const [scope, setScope] = useState(config.scope ?? '');
    const sites = config.sites ?? [];
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('tree.failed'), config.api, scope), [config.api, scope]);
    const [chosen, setChosen] = useState<Chosen[]>(() => chosenOf(select));
    const [picking, setPicking] = useState<Chosen[] | null>(null);
    const [adding, setAdding] = useState(false);
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    // The name of the entry being created (shown as a chip with a spinner) and the ids that just arrived (their chip pops in).
    const [pending, setPending] = useState<string | null>(null);
    const [fresh, setFresh] = useState<ReadonlySet<number>>(new Set());
    const addBox = useRef<HTMLDivElement>(null);
    const [suggestions, setSuggestions] = useState<NodeDto[] | null>(null);
    const [suggesting, setSuggesting] = useState(false);
    const turnedDown = useRef<Set<number>>(new Set());
    const max = config.multiple ? config.maxEntries : 1;

    // The choice as it is now, whatever render a pending answer comes back to (the render's `chosen` is the one of when the request left).
    const chosenRef = useRef(chosen);
    chosenRef.current = chosen;

    const apply = useCallback((entries: Chosen[]): void => {
        chosenRef.current = entries;
        setChosen(entries);
        writeSelect(select, entries);
    }, [select]);

    /** Marks entries as just added: their chip pops in, and the mark is gone after a moment. */
    const freshTimers = useRef(new Map<number, number>());
    const markFresh = useCallback((ids: readonly number[]): void => {
        setFresh((current) => new Set([...current, ...ids]));
        for (const id of ids) {
            // Marked again: the mark lasts from now, not from the first time.
            window.clearTimeout(freshTimers.current.get(id));
            freshTimers.current.set(id, window.setTimeout(() => {
                freshTimers.current.delete(id);
                setFresh((current) => new Set([...current].filter((other) => other !== id)));
            }, FRESH_MS));
        }
    }, []);
    useEffect(() => {
        const timers = freshTimers.current;

        return () => {
            timers.forEach((timer) => window.clearTimeout(timer));
            timers.clear();
        };
    }, []);

    const toggle = (node: NodeDto): void => {
        setPicking((current) => {
            const list = current ?? [];
            if (list.some((entry) => entry.id === node.id)) {
                return list.filter((entry) => entry.id !== node.id);
            }
            const next = { id: node.id, name: node.name };

            return max === 1 ? [next] : [...list, next];
        });
    };

    const create = async (): Promise<void> => {
        const text = name.trim();
        if (text === '' || config.createUrl === null) {
            return;
        }
        const language = languageOf(config);
        setBusy(true);
        setPending(text);
        const result = await api.create(config.createUrl, {
            identifier: slugify(text),
            names: { [language]: text },
            mainLanguage: language,
            parentId: config.rootEntryId > 0 ? config.rootEntryId : null,
        });
        setBusy(false);
        setPending(null);
        if (!result.ok) {
            notify('error', result.message === '' ? t('field.add_failed') : result.message);

            return;
        }
        const entry = { id: result.data.id, name: text };
        // The choice as it is when the answer comes, not when the request left.
        const now = chosenRef.current;
        apply(max === 1 ? [entry] : max > 0 && now.length >= max ? now : [...now, entry]);
        if (max === 1 || max <= 0 || now.length < max) {
            markFresh([entry.id]);
        }
        setName('');
        setAdding(false);
    };

    const room = (list: readonly Chosen[]): boolean => max === 1 || max <= 0 || list.length < max;

    /** The next entries nearest in meaning to the text of the form: the ones already chosen or turned down (or just shown) are left out. */
    const suggest = async (): Promise<void> => {
        if (config.suggest === null) {
            return;
        }
        const text = gatherText(select, config.suggest.fieldTypes);
        if (text.trim() === '') {
            setSuggestions([]);

            return;
        }
        for (const shown of suggestions ?? []) {
            turnedDown.current.add(shown.id);
        }
        setSuggesting(true);
        const result = await api.suggest(config.suggest.url, { text, exclude: [...chosen.map((entry) => entry.id), ...turnedDown.current], rootEntryId: config.rootEntryId });
        setSuggesting(false);
        if (!result.ok) {
            notify('error', result.message === '' ? t('field.suggest_failed') : result.message);

            return;
        }
        setSuggestions(result.data.suggestions);
    };

    const accept = (nodes: readonly NodeDto[]): void => {
        let next = [...chosen];
        for (const node of nodes) {
            if (next.some((entry) => entry.id === node.id)) {
                continue;
            }
            if (max === 1) {
                next = [{ id: node.id, name: node.name }];
            } else if (room(next)) {
                next = [...next, { id: node.id, name: node.name }];
            }
        }
        apply(next);
        markFresh(next.filter((entry) => !chosen.some((before) => before.id === entry.id)).map((entry) => entry.id));
        const taken = new Set(next.map((entry) => entry.id));
        setSuggestions((current) => (current ?? []).filter((node) => !taken.has(node.id)));
    };

    const reject = (node: NodeDto): void => {
        turnedDown.current.add(node.id);
        setSuggestions((current) => (current ?? []).filter((other) => other.id !== node.id));
    };

    const full = max > 0 && picking !== null && picking.length >= max;
    const title = max === 1 ? t('field.dialog_one') : t('field.dialog');

    return (
        <AdminProviders t={t} className="masilia-taxonomy-react">
            <div className="masilia-taxonomy-field__chips" aria-live="polite">
                {chosen.length === 0 && pending === null ? <Muted>{t('field.none')}</Muted> : null}
                {chosen.map((entry) => (
                    <span key={entry.id} className={`masilia-taxonomy-chip${fresh.has(entry.id) ? ' masilia-taxonomy-chip--new' : ''}`}>
                        <Chip isDeletable={!config.disabled} disabled={busy} onDelete={() => apply(chosen.filter((other) => other.id !== entry.id))}>{entry.name}</Chip>
                    </span>
                ))}
                {pending !== null ? (
                    <span className="masilia-taxonomy-chip masilia-taxonomy-chip--new masilia-taxonomy-chip--pending">
                        <Chip isDeletable={false} disabled><Spinner label={t('field.creating', { name: pending })} />{pending}</Chip>
                    </span>
                ) : null}
            </div>
            {config.disabled ? null : (
                <div className="masilia-taxonomy-field__actions">
                    <Button type="secondary" size="small" disabled={busy} onClick={() => setPicking(chosen)}>{chosen.length === 0 ? t('field.select') : t('field.change')}</Button>
                    {config.suggest !== null ? (
                        <Button type="secondary" size="small" icon={suggestions === null ? 'ai' : 'arrows-reload'} disabled={suggesting || busy} onClick={() => void suggest()}>{suggesting ? <Spinner label={t('field.suggesting')} /> : null}{suggestions === null ? t('field.suggest') : t('field.suggest_again')}</Button>
                    ) : null}
                    {config.createUrl !== null && !adding ? (
                        <Button type="secondary" size="small" icon="add" onClick={() => { setAdding(true); window.setTimeout(() => addBox.current?.querySelector('input')?.focus(), 0); }}>{t('field.add')}</Button>
                    ) : null}
                </div>
            )}
            {suggestions !== null && !config.disabled ? (
                <div className="masilia-taxonomy-field__suggest">
                    <Muted>{suggestions.length === 0 ? t('field.suggest_none') : t('field.suggest_title')}</Muted>
                    <div className="masilia-taxonomy-field__chips">
                        {suggestions.map((node) => (
                            <span key={node.id} className="masilia-taxonomy-chip masilia-taxonomy-chip--suggested">
                                <Chip disabled={busy} onDelete={() => reject(node)}>
                                    <button type="button" className="masilia-taxonomy-chip__add" disabled={busy || (!room(chosen) && max !== 1)} aria-label={t('field.suggest_add', { name: node.name })} title={node.path !== undefined && node.path.length > 0 ? node.path.join(' › ') : undefined} onClick={() => accept([node])}>+ {node.name}</button>
                                </Chip>
                            </span>
                        ))}
                    </div>
                    {suggestions.length > 1 && max !== 1 ? (
                        <Button type="secondary" size="small" icon="add" disabled={busy} onClick={() => accept(suggestions)}>{t('field.suggest_add_all')}</Button>
                    ) : null}
                </div>
            ) : null}
            {adding ? (
                <div
                    ref={addBox}
                    className="masilia-taxonomy-field__add"
                    // Enter creates the entry: it must not submit the whole content form.
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
                            event.preventDefault();
                            void create();
                        }
                    }}
                >
                    <InlineInput value={name} onChange={setName} ariaLabel={t('field.add_name')} placeholder={t('field.add_name')} disabled={busy} />
                    <Button type="primary" size="small" disabled={busy || name.trim() === ''} onClick={() => void create()}>{busy ? <Spinner label={t('field.creating', { name })} /> : null}{t('field.add_create')}</Button>
                    <Button type="tertiary" size="small" disabled={busy} onClick={() => { setAdding(false); setName(''); }}>{t('action.cancel')}</Button>
                </div>
            ) : null}

            {picking !== null ? (
                <Portal>
                    <Dialog
                        title={title}
                        variant="center"
                        onClose={() => setPicking(null)}
                        footer={(
                            <>
                                <Button type="tertiary" onClick={() => setPicking(null)}>{t('action.cancel')}</Button>
                                <Button type="primary" onClick={() => { apply(picking); setPicking(null); }}>{t('field.apply')}</Button>
                            </>
                        )}
                    >
                        <div className="masilia-taxonomy-picker">
                        {max > 1 ? <p><Muted>{t('field.hint', { max })}</Muted></p> : null}
                        {sites.length > 1 ? (
                            <DropdownField label={t('tree.site')} value={scope} options={sites.map((item) => ({ value: item.scope, label: item.label }))} onChange={setScope} />
                        ) : null}
                        <PickerTree
                            api={api}
                            taxonomy={config.taxonomy}
                            language={languageOf(config)}
                            rootEntryId={config.rootEntryId}
                            entryType={config.contentType === '' ? undefined : config.contentType}
                            mode={max === 1 ? 'single' : 'multiple'}
                            chosen={picking.map((entry) => entry.id)}
                            // A hidden entry is not offered, but one already on the content can be taken off; the limit greys the rest.
                            isDisabled={(node) => !picking.some((entry) => entry.id === node.id) && (node.hidden || (full && max !== 1))}
                            onChoose={(node) => (node === null ? undefined : toggle(node))}
                        />
                        </div>
                    </Dialog>
                </Portal>
            ) : null}
        </AdminProviders>
    );
}
