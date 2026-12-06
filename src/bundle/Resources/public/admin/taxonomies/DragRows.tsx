import React from 'react';
import { useDraggable, useDroppable } from '@dnd-kit/core';
import { CSS } from '@dnd-kit/utilities';

import { IconSvg } from '@masilia-admin-kit/IconSvg';

import { t } from './messages';
import { dragId, dropId } from './rows';

interface EntryNameProps {
    id: number;
    name: string;
    level: number;
    /** Whether this entry can be moved (the user may manage, and the table is not filtered by a search) */
    draggable: boolean;
    /** Whether a drag is running and may drop on this entry */
    accepting: boolean;
}

/** The name cell of a row: a handle to drag the entry, and a place to drop another one below it. */
export function EntryName({ id, name, level, draggable, accepting }: EntryNameProps): React.ReactElement {
    const drag = useDraggable({ id: dragId(id), disabled: !draggable });
    const drop = useDroppable({ id: dropId(id), disabled: !accepting });

    return (
        <span
            ref={drop.setNodeRef}
            className={`masilia-taxonomies-name${drop.isOver && accepting ? ' masilia-taxonomies-name--over' : ''}`}
            style={{ paddingInlineStart: `${(level - 1) * 1.5}rem` }}
        >
            {draggable ? (
                <button
                    type="button"
                    ref={drag.setNodeRef}
                    className="masilia-taxonomies-handle"
                    title={t('drag.handle', { name })}
                    aria-label={t('drag.handle', { name })}
                    style={{ transform: CSS.Translate.toString(drag.transform), opacity: drag.isDragging ? 0.5 : undefined }}
                    {...drag.attributes}
                    {...drag.listeners}
                >
                    <IconSvg name="drag" size="tiny" />
                </button>
            ) : null}
            {level > 1 ? '↳ ' : ''}<strong>{name}</strong>
        </span>
    );
}

/** The place at the top of the table that takes an entry to the top level, shown while a drag runs. */
export function RootDrop(): React.ReactElement {
    const drop = useDroppable({ id: dropId(null) });

    return (
        <div ref={drop.setNodeRef} className={`masilia-taxonomies-root${drop.isOver ? ' masilia-taxonomies-root--over' : ''}`}>
            {t('drag.root')}
        </div>
    );
}
