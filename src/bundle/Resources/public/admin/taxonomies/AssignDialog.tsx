import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { FormStack, Muted } from '@masilia-admin-kit/Layout';
import { notify } from '@masilia-admin-kit/notify';
import { UdwPicker } from '@masilia-admin-kit/UdwPicker';
import type { PickedLocation } from '@masilia-admin-kit/udw';
import { Button } from '@masilia-admin-kit/ids';
import type { Api } from './api';
import { t } from './messages';
import type { AssignResult, TaxonomyData } from './types';

interface AssignDialogProps {
    api: Api;
    data: TaxonomyData;
    entryId: number;
    name: string;
    /** The configuration of the admin's content picker (`ibexa_udw_config('single')`) */
    udw: Record<string, unknown>;
    /** Called when something changed, so the page asks the server again */
    onChanged: () => void;
    onClose: () => void;
}

/** Gives an entry to several contents, or takes it off them, through one field. The contents are picked one by one in the content tree. */
export function AssignDialog({ api, data, entryId, name, udw, onChanged, onClose }: AssignDialogProps): React.ReactElement {
    const [field, setField] = useState(data.fields[0]?.identifier ?? '');
    const [picked, setPicked] = useState<Array<{ id: number; name: string }>>([]);
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<AssignResult | null>(null);
    const [error, setError] = useState<string | undefined>(undefined);

    const pick = (location: PickedLocation): void => {
        setResult(null);
        setPicked((list) => (list.some((item) => item.id === location.contentId) ? list : [...list, { id: location.contentId, name: location.name }]));
    };

    const submit = async (mode: 'add' | 'remove'): Promise<void> => {
        setBusy(true);
        setError(undefined);
        const answer = await api.assign(entryId, field, picked.map((item) => item.id), mode);
        setBusy(false);
        if (!answer.ok) {
            setError(answer.message);

            return;
        }
        setResult(answer.data);
        if (answer.data.done.length > 0) {
            notify('success', t('assign.done', { count: answer.data.done.length }));
            onChanged();
        }
        // What was done leaves the list; what was left alone stays, with its reason.
        setPicked((list) => list.filter((item) => !answer.data.done.includes(item.id)));
    };

    const nameOfContent = (id: string): string => picked.find((item) => String(item.id) === id)?.name ?? `#${id}`;

    return (
        <Dialog
            title={t('assign.title', { name })}
            variant="center"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.close')}</Button>
                    <Button type="secondary" disabled={busy || field === '' || picked.length === 0} onClick={() => void submit('remove')}>{t('assign.remove')}</Button>
                    <Button type="primary" disabled={busy || field === '' || picked.length === 0} onClick={() => void submit('add')}>{t('assign.add')}</Button>
                </>
            )}
        >
            <FormStack>
                {error !== undefined ? <Alert type="error" title={error} /> : null}
                {data.fields.length === 0 ? <Muted>{t('assign.field.none')}</Muted> : (
                    <DropdownField
                        label={t('assign.field')}
                        value={field}
                        options={data.fields.map((item) => ({ value: item.identifier, label: t('assign.field.types', { field: item.identifier, types: item.types.join(', ') }) }))}
                        onChange={setField}
                    />
                )}
                <UdwPicker
                    label={t('assign.picked')}
                    config={udw}
                    title={t('assign.udw')}
                    value={null}
                    onPick={pick}
                    chooseLabel={t('assign.pick')}
                    changeLabel={t('assign.pick.again')}
                    clearLabel={t('action.close')}
                    emptyLabel={t('assign.none')}
                    unavailableLabel={t('ui.failed')}
                    disabled={data.fields.length === 0}
                />
                {picked.length > 0 ? (
                    <ul>
                        {picked.map((item) => (
                            <li key={item.id}>
                                {item.name} <IconButton icon="discard" label={t('assign.remove_item', { name: item.name })} onClick={() => setPicked((list) => list.filter((other) => other.id !== item.id))} />
                            </li>
                        ))}
                    </ul>
                ) : null}
                {result !== null && Object.keys(result.skipped).length > 0 ? (
                    <Alert type="warning" title={t('assign.skipped')}>
                        <ul>
                            {Object.entries(result.skipped).map(([id, reason]) => <li key={id}>{nameOfContent(id)}: {reason}</li>)}
                        </ul>
                    </Alert>
                ) : null}
            </FormStack>
        </Dialog>
    );
}
