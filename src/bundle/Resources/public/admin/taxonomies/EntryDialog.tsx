import React, { useState } from 'react';

import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextField } from '@masilia-admin-kit/Field';
import { FormStack } from '@masilia-admin-kit/Layout';
import { FormError } from '@masilia-admin-kit/FormError';
import { messageFor } from '@masilia-admin-kit/http';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { Button } from '@masilia-admin-kit/ids';
import { t } from './messages';
import { nameOf, parentOptions, slugify } from './rows';
import type { EntryDto, EntryInput, TaxonomyData } from './types';

interface EntryDialogProps {
    data: TaxonomyData;
    /** The entry being edited, or null to create one */
    entry: EntryDto | null;
    /** For a new entry: the entry it goes below (null: at the top) */
    parentId: number | null;
    saving: boolean;
    error?: string;
    problems: readonly FieldProblem[];
    onSave: (input: EntryInput) => void;
    onClose: () => void;
}

/** The form of an entry in a panel: its name in each language, its identifier, where it goes, an icon and a colour. */
export function EntryDialog({ data, entry, parentId, saving, error, problems, onSave, onClose }: EntryDialogProps): React.ReactElement {
    const main = entry?.mainLanguage ?? data.mainLanguage;
    const [names, setNames] = useState<Record<string, string>>({ ...(entry?.names ?? {}) });
    const [identifier, setIdentifier] = useState(entry?.identifier ?? '');
    const [identifierTouched, setIdentifierTouched] = useState(entry !== null);
    const [parent, setParent] = useState<string>(parentId === null ? '' : String(parentId));
    const [icon, setIcon] = useState(entry?.icon ?? '');
    const [color, setColor] = useState(entry?.color ?? '');

    const setName = (code: string, value: string): void => {
        setNames({ ...names, [code]: value });
        if (code === main && !identifierTouched) {
            setIdentifier(slugify(value));
        }
    };

    const languages = data.languages.length > 0 ? data.languages : [{ code: main, name: main }];
    const title = entry === null ? t('form.title.create') : t('form.title.edit', { name: nameOf(entry, main) });

    return (
        <Dialog
            title={title}
            variant="panel"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.cancel')}</Button>
                    <Button
                        type="primary"
                        disabled={saving || (names[main] ?? '').trim() === '' || identifier.trim() === ''}
                        onClick={() => onSave({ identifier: identifier.trim(), names, mainLanguage: main, parentId: parent === '' ? null : Number(parent), icon: icon.trim(), color: color.trim() })}
                    >
                        {t('action.save')}
                    </Button>
                </>
            )}
        >
            <FormStack>
                {error !== undefined ? <FormError>{error}</FormError> : null}
                {languages.map((language) => (
                    <TextField
                        key={language.code}
                        label={t('form.name', { language: language.name })}
                        value={names[language.code] ?? ''}
                        onChange={(value) => setName(language.code, value)}
                        required={language.code === main}
                        error={language.code === main ? messageFor(problems, 'names') : undefined}
                    />
                ))}
                <TextField
                    label={t('form.identifier')}
                    hint={t('form.identifier.hint')}
                    value={identifier}
                    onChange={(value) => { setIdentifierTouched(true); setIdentifier(value); }}
                    required
                    error={messageFor(problems, 'identifier')}
                />
                {entry === null ? (
                    <DropdownField
                        label={t('form.parent')}
                        value={parent}
                        emptyLabel={t('form.parent.none')}
                        options={parentOptions(data.entries, null, main)}
                        onChange={setParent}
                        error={messageFor(problems, 'parentId')}
                    />
                ) : null}
                <TextField label={t('form.icon')} value={icon} onChange={setIcon} placeholder="tag" />
                <TextField label={t('form.color')} value={color} onChange={setColor} placeholder="#1A56DB" />
            </FormStack>
        </Dialog>
    );
}
