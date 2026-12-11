import React, { useCallback, useMemo, useRef, useState } from 'react';

import { AdminProviders, Dialog, Muted } from '@masilia-admin-kit';
import { notify } from '@masilia-admin-kit/lib';
import { Button } from '@masilia-admin-kit/ids';

import { createApi } from '../tree/api';
import { t } from '../tree/messages';
import { PickerTree } from '../tree/PickerTree';
import { Portal } from '../tree/Portal';
import type { NodeDto } from '../tree/types';
import { slugify } from '../js/slug.js';

/** What the Twig widget of the field gives the script (data-config). */
export interface FieldConfig {
    api: string;
    taxonomy: string;
    rootEntryId: number;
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

/** The text of an HTML or XML value (a rich text keeps its markup in the hidden textarea), without the tags. */
function plain(value: string): string {
    return value.trim().startsWith('<') ? new DOMParser().parseFromString(value, 'text/html').body.textContent ?? '' : value;
}

/**
 * What the editor has written so far in the content form: the text fields of the types in `fieldTypes` (`ibexa-field-edit--<type>`), or,
 * when the form marks none, every text input, textarea and rich text of the form but the taxonomy fields themselves.
 */
export function gatherText(select: HTMLSelectElement, fieldTypes: readonly string[]): string {
    const scope: ParentNode = select.closest('form') ?? document;
    const read = (nodes: Iterable<Element>): string[] => {
        const parts: string[] = [];
        for (const node of nodes) {
            if (node.closest('.js-masilia-taxonomy-field') !== null) {
                continue;
            }
            const editable = node instanceof HTMLElement && node.isContentEditable ? node.innerText : null;
            const value = editable ?? (node instanceof HTMLInputElement || node instanceof HTMLTextAreaElement ? plain(node.value) : '');
            if (value.trim() !== '') {
                parts.push(value.trim());
            }
        }

        return parts;
    };
    const fields = [...scope.querySelectorAll('[class*="ibexa-field-edit--"]')].filter((node) => fieldTypes.some((type) => node.classList.contains(`ibexa-field-edit--${type}`)));
    const inside = (nodes: Element[]): Element[] => nodes.flatMap((node) => [...node.querySelectorAll('input[type="text"], textarea, [contenteditable="true"]')]);
    const found = read(inside(fields));

    // a rich text is read twice (its editable and its hidden XML): each text once
    return [...new Set(found.length > 0 ? found : read(scope.querySelectorAll('input[type="text"]:not([name*="token"]), textarea, [contenteditable="true"]')))].join('\n');
}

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
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('tree.failed'), config.api), [config.api]);
    const [chosen, setChosen] = useState<Chosen[]>(() => chosenOf(select));
    const [picking, setPicking] = useState<Chosen[] | null>(null);
    const [adding, setAdding] = useState(false);
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const nameInput = useRef<HTMLInputElement>(null);
    const [suggestions, setSuggestions] = useState<NodeDto[] | null>(null);
    const [suggesting, setSuggesting] = useState(false);
    const turnedDown = useRef<Set<number>>(new Set());
    const max = config.multiple ? config.maxEntries : 1;

    const apply = useCallback((entries: Chosen[]): void => {
        setChosen(entries);
        writeSelect(select, entries);
    }, [select]);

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
        const result = await api.create(config.createUrl, {
            identifier: slugify(text),
            names: { [language]: text },
            mainLanguage: language,
            parentId: config.rootEntryId > 0 ? config.rootEntryId : null,
        });
        setBusy(false);
        if (!result.ok) {
            notify('error', result.message === '' ? t('field.add_failed') : result.message);

            return;
        }
        const entry = { id: result.data.id, name: text };
        apply(max === 1 ? [entry] : max > 0 && chosen.length >= max ? chosen : [...chosen, entry]);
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
            <div className="masilia-taxonomy-field__chips">
                {chosen.length === 0 ? <Muted>{t('field.none')}</Muted> : chosen.map((entry) => (
                    <span key={entry.id} className="masilia-taxonomy-chip">
                        {entry.name}
                        {config.disabled ? null : (
                            <button type="button" className="masilia-taxonomy-chip__remove" aria-label={t('field.remove', { name: entry.name })} onClick={() => apply(chosen.filter((other) => other.id !== entry.id))}>×</button>
                        )}
                    </span>
                ))}
            </div>
            {config.disabled ? null : (
                <div className="masilia-taxonomy-field__actions">
                    <Button type="secondary" size="small" onClick={() => setPicking(chosen)}>{chosen.length === 0 ? t('field.select') : t('field.change')}</Button>
                    {config.suggest !== null ? (
                        <Button type="tertiary" size="small" disabled={suggesting} onClick={() => void suggest()}>{suggestions === null ? t('field.suggest') : t('field.suggest_again')}</Button>
                    ) : null}
                    {config.createUrl !== null && !adding ? (
                        <Button type="tertiary" size="small" onClick={() => { setAdding(true); window.setTimeout(() => nameInput.current?.focus(), 0); }}>{t('field.add')}</Button>
                    ) : null}
                </div>
            )}
            {suggestions !== null && !config.disabled ? (
                <div className="masilia-taxonomy-field__suggest">
                    <Muted>{suggestions.length === 0 ? t('field.suggest_none') : t('field.suggest_title')}</Muted>
                    <div className="masilia-taxonomy-field__chips">
                        {suggestions.map((node) => (
                            <span key={node.id} className="masilia-taxonomy-chip masilia-taxonomy-chip--suggested">
                                <button type="button" className="masilia-taxonomy-chip__add" disabled={!room(chosen) && max !== 1} aria-label={t('field.suggest_add', { name: node.name })} title={node.path !== undefined && node.path.length > 0 ? node.path.join(' › ') : undefined} onClick={() => accept([node])}>+ {node.name}</button>
                                <button type="button" className="masilia-taxonomy-chip__remove" aria-label={t('field.suggest_reject')} title={t('field.suggest_reject')} onClick={() => reject(node)}>×</button>
                            </span>
                        ))}
                    </div>
                    {suggestions.length > 1 && max !== 1 ? (
                        <Button type="tertiary" size="small" onClick={() => accept(suggestions)}>{t('field.suggest_add_all')}</Button>
                    ) : null}
                </div>
            ) : null}
            {adding ? (
                <div className="masilia-taxonomy-field__add">
                    <input
                        ref={nameInput}
                        type="text"
                        className="ibexa-input ibexa-input--text form-control"
                        value={name}
                        placeholder={t('field.add_name')}
                        aria-label={t('field.add_name')}
                        onChange={(event) => setName(event.target.value)}
                        // Enter creates the entry: it must not submit the whole content form.
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                void create();
                            }
                        }}
                    />
                    <Button type="primary" size="small" disabled={busy || name.trim() === ''} onClick={() => void create()}>{t('field.add_create')}</Button>
                    <Button type="tertiary" size="small" onClick={() => { setAdding(false); setName(''); }}>{t('action.cancel')}</Button>
                </div>
            ) : null}

            {picking !== null ? (
                <Portal>
                    <Dialog
                        title={title}
                        variant="panel"
                        onClose={() => setPicking(null)}
                        footer={(
                            <>
                                <Button type="tertiary" onClick={() => setPicking(null)}>{t('action.cancel')}</Button>
                                <Button type="primary" onClick={() => { apply(picking); setPicking(null); }}>{t('field.apply')}</Button>
                            </>
                        )}
                    >
                        {max > 1 ? <p><Muted>{t('field.hint', { max })}</Muted></p> : null}
                        <PickerTree
                            api={api}
                            taxonomy={config.taxonomy}
                            language={languageOf(config)}
                            rootEntryId={config.rootEntryId}
                            mode={max === 1 ? 'single' : 'multiple'}
                            chosen={picking.map((entry) => entry.id)}
                            // A hidden entry is not offered, but one already on the content can be taken off; the limit greys the rest.
                            isDisabled={(node) => !picking.some((entry) => entry.id === node.id) && (node.hidden || (full && max !== 1))}
                            onChoose={(node) => (node === null ? undefined : toggle(node))}
                        />
                    </Dialog>
                </Portal>
            ) : null}
        </AdminProviders>
    );
}
