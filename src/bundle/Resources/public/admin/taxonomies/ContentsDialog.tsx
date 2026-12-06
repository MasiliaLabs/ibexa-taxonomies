import React, { useEffect, useState } from 'react';

import { Dialog } from '@masilia-admin-kit/Dialog';
import { Muted } from '@masilia-admin-kit/Layout';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { Button } from '@masilia-admin-kit/ids';
import type { Api } from './api';
import { t } from './messages';
import type { ContentsDto, EntryDto } from './types';

interface ContentsDialogProps {
    api: Api;
    entry: EntryDto;
    name: string;
    onClose: () => void;
}

/** The contents that use an entry, each a link to its page in the admin. */
export function ContentsDialog({ api, entry, name, onClose }: ContentsDialogProps): React.ReactElement {
    const [contents, setContents] = useState<ContentsDto | null>(null);

    useEffect(() => {
        void api.contents(entry.id).then((result) => setContents(result.ok ? result.data : { total: 0, items: [] }));
    }, [api, entry.id]);

    return (
        <Dialog
            title={t('contents.title', { name })}
            variant="center"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={<Button type="primary" onClick={onClose}>{t('action.close')}</Button>}
        >
            {contents === null ? <Muted><Spinner label={t('ui.loading')} /></Muted> : null}
            {contents !== null && contents.items.length === 0 ? <Muted>{t('contents.empty')}</Muted> : null}
            {contents !== null && contents.items.length > 0 ? (
                <ul>
                    {contents.items.map((item) => <li key={item.id}>{item.url !== null ? <a href={item.url}>{item.name}</a> : item.name}</li>)}
                </ul>
            ) : null}
            {contents !== null && contents.total > contents.items.length ? <Muted>{t('contents.more', { count: contents.total - contents.items.length })}</Muted> : null}
        </Dialog>
    );
}
