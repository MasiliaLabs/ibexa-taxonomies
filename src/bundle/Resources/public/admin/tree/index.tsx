import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { TreeApp } from './TreeApp';
import type { TreeConfig } from './types';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
}

function config(container: HTMLElement): TreeConfig | null {
    try {
        return JSON.parse(container.dataset.config ?? '') as TreeConfig;
    } catch {
        return null;
    }
}

/**
 * Mounts the tree where a page has `.js-masilia-taxonomy-tree` (the left of the folder and the entries, in place of the content tree). The
 * page hands over what it knows in `data-config`: the API address, the taxonomy, the entry shown, the languages and the address patterns.
 */
function mount(): void {
    // "Edit" in the menu of a row opens the entry with this mark: the native Edit button of the view (language choice included) is pressed.
    if (window.location.hash === '#masilia-edit') {
        window.history.replaceState(null, '', window.location.pathname + window.location.search);
        document.getElementById('content__sidebar_right__edit-tab')?.click();
    }

    const client = (window as unknown as { ReactDOMClient?: ReactDomClient }).ReactDOMClient;
    const container = document.querySelector<HTMLElement>('.js-masilia-taxonomy-tree');
    if (client === undefined || container === null || container.dataset.mounted === 'true') {
        return;
    }
    const given = config(container);
    if (given === null) {
        return;
    }
    container.dataset.mounted = 'true';
    client.createRoot(container).render(<StrictMode><TreeApp config={given} /></StrictMode>);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
