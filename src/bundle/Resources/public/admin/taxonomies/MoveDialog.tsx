import React, { useState } from 'react';

import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { FormStack } from '@masilia-admin-kit/Layout';
import { FormError } from '@masilia-admin-kit/FormError';
import { Button } from '@masilia-admin-kit/ids';
import { t } from './messages';
import { nameOf, parentOptions } from './rows';
import type { EntryDto, TaxonomyData } from './types';

interface MoveDialogProps {
    data: TaxonomyData;
    entry: EntryDto;
    saving: boolean;
    error?: string;
    onMove: (parentId: number | null) => void;
    onClose: () => void;
}

/** Where an entry goes: under another entry (not itself, not what is below it), or to the top. */
export function MoveDialog({ data, entry, saving, error, onMove, onClose }: MoveDialogProps): React.ReactElement {
    const [parent, setParent] = useState(entry.parentId === null ? '' : String(entry.parentId));

    return (
        <Dialog
            title={t('move.title', { name: nameOf(entry, data.mainLanguage) })}
            variant="center"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.cancel')}</Button>
                    <Button type="primary" disabled={saving} onClick={() => onMove(parent === '' ? null : Number(parent))}>{t('action.save')}</Button>
                </>
            )}
        >
            <FormStack>
                {error !== undefined ? <FormError>{error}</FormError> : null}
                <DropdownField label={t('move.parent')} value={parent} emptyLabel={t('form.parent.none')} options={parentOptions(data.entries, entry.id, data.mainLanguage)} onChange={setParent} />
            </FormStack>
        </Dialog>
    );
}
