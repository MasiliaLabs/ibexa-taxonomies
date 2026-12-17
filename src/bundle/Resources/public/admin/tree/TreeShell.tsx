import React from 'react';
import type { KeyboardEvent, MouseEvent, ReactNode } from 'react';
import {
    asyncDataLoaderFeature,
    dragAndDropFeature,
    hotkeysCoreFeature,
    keyboardDragAndDropFeature,
    selectionFeature,
    syncDataLoaderFeature,
} from '@headless-tree/core';
import type { DragTarget, ItemInstance, TreeInstance } from '@headless-tree/core';

import { buttonClassName } from '@masilia-admin-kit/lib';
import { IconSvg } from '@masilia-admin-kit';

/** The width of one level of a tree, in pixels: the one of the connectors of tree.scss (the dotted lines are drawn from it). */
export const TREE_INDENT = 16;

/**
 * Brings a focused row into view only when it is out of it. The default of the library puts the row at the top of the page, which moves
 * the whole page under the pointer when a row is pressed to be dragged.
 */
export function scrollToItem<T>(item: ItemInstance<T>): void {
    item.getElement()?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}

/** What a tree does when its data is at hand (the menu, the field): keys, selection, drag and drop with the keyboard too. */
export const SYNC_FEATURES = [syncDataLoaderFeature, selectionFeature, hotkeysCoreFeature, dragAndDropFeature, keyboardDragAndDropFeature];

/** What a tree does when its children are fetched when a node is opened (the content tree). */
export const ASYNC_FEATURES = [asyncDataLoaderFeature, selectionFeature, hotkeysCoreFeature, dragAndDropFeature, keyboardDragAndDropFeature];

/**
 * Where a drop lands, from what the library says: the id of the item it lands under and, when it lands between two items, the index among
 * its children counted after the dragged item has left (nothing: on the item itself, at the end of its children).
 */
export function dropTargetOf<T>(target: DragTarget<T>): { itemId: string; insertionIndex?: number } {
    return { itemId: target.item.getId(), ...('insertionIndex' in target ? { insertionIndex: target.insertionIndex } : {}) };
}

interface TreeShellProps<T> {
    tree: TreeInstance<T>;
    /** Read by assistive technologies: what the tree is */
    label: string;
    /** The rows, drawn by the caller from `tree.getItems()` */
    children: ReactNode;
    /** Shown inside the tree, under the rows (an empty tree says what to do) */
    footer?: ReactNode;
    /** Another class of the frame (the tree of the page has a root row above it: it is moved one level in) */
    className?: string;
}

/** The frame of a tree: the element that takes the keys and the drops, and the line that shows where a drop would land. */
export function TreeShell<T>({ tree, label, children, footer, className }: TreeShellProps<T>): React.ReactElement {
    return (
        <div {...tree.getContainerProps(label)} className={className === undefined ? 'masilia-taxonomy-treebox' : `masilia-taxonomy-treebox ${className}`}>
            {children}
            <div className="masilia-taxonomy-treebox__dropline" style={tree.getDragLineStyle()} aria-hidden="true" />
            {footer}
        </div>
    );
}

interface TreeRowShellProps<T> {
    item: ItemInstance<T>;
    selected?: boolean;
    /** The item cannot be dragged or used as it is (greyed, kept for the way down) */
    muted?: boolean;
    /** A click opens or closes a folder (the default of the library); false: a click only selects, the row has its own button to open it */
    toggleOnClick?: boolean;
    children: ReactNode;
}

/**
 * A row: an element that is the tree item (keys, focus, drag) and holds what the caller draws in it. It is not a button, because a row
 * has buttons of its own (open, the menu of the row).
 */
export function TreeRowShell<T>({ item, selected = false, muted = false, toggleOnClick = true, children }: TreeRowShellProps<T>): React.ReactElement {
    const classes = [
        'masilia-taxonomy-row',
        selected ? 'masilia-taxonomy-row--selected' : '',
        muted ? 'masilia-taxonomy-row--muted' : '',
        item.isDragTarget() ? 'masilia-taxonomy-row--drop' : '',
        item.isFocused() ? 'masilia-taxonomy-row--focused' : '',
    ];

    const props = item.getProps();
    const level = item.getItemMeta().level;
    const onClick = toggleOnClick
        ? props.onClick
        : (): void => {
              item.setFocused();
              item.primaryAction();
          };

    return (
        <div {...props} onClick={onClick} className={classes.filter(Boolean).join(' ')} data-level={level} style={{ '--level': level } as React.CSSProperties}>
            {children}
        </div>
    );
}

/**
 * A control inside a row (a button, the menu of the row): the keys and the clicks it gets are its own, not the row's (Enter on a button
 * would open the item, a drag would start from a click).
 */
export function RowControls({ children }: { children: ReactNode }): React.ReactElement {
    const keep = (event: KeyboardEvent | MouseEvent): void => event.stopPropagation();

    return (
        <span className="masilia-taxonomy-row__controls" onKeyDown={keep} onClick={keep} onDoubleClick={keep}>
            {children}
        </span>
    );
}

/** The icon of a row: the one of the content type, as the native tree draws it. */
export function RowIcon({ name }: { name: string }): React.ReactElement {
    return (
        <span className="masilia-taxonomy-item__icon">
            <IconSvg name={name} size="small-medium" />
        </span>
    );
}

interface TreeHeaderProps {
    /** The title (the label of the taxonomy) */
    label: string;
    collapsed: boolean;
    onToggle: () => void;
    /** The options of the tree (the menu with the three dots), when there are some */
    menu?: ReactNode;
    /** The text of the button that folds the panel and the one that shows it again */
    collapseLabel: string;
    expandLabel: string;
}

/**
 * The head of the panel, as the one of Ibexa's content tree: a button that folds the panel, the icon and the title, the menu of the tree.
 * Folded, only the button stays (with the icon of the tree and a caret that points at the page).
 */
export function TreeHeader({ label, collapsed, onToggle, menu = null, collapseLabel, expandLabel }: TreeHeaderProps): React.ReactElement {
    const toggle = (
        <button type="button" className={buttonClassName('tertiary', { noText: true, extra: 'masilia-taxonomy-header__toggle' })} aria-expanded={!collapsed} title={collapsed ? expandLabel : collapseLabel} aria-label={collapsed ? expandLabel : collapseLabel} onClick={onToggle}>
            {collapsed ? <IconSvg name="content-tree" size="small-medium" /> : null}
            <IconSvg name={collapsed ? 'caret-next' : 'caret-back'} size={collapsed ? 'tiny' : 'small-medium'} />
        </button>
    );
    if (collapsed) {
        return toggle;
    }

    return (
        <div className="masilia-taxonomy-header">
            {toggle}
            <h2 className="masilia-taxonomy-header__name" title={label}>
                <IconSvg name="content-tree" size="small-medium" />
                {label}
            </h2>
            <div className="masilia-taxonomy-header__options">{menu}</div>
        </div>
    );
}
