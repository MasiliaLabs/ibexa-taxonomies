import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { FieldApp } from './FieldApp';
import type { FieldConfig } from './FieldApp';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
}

function config(container: HTMLElement): FieldConfig | null {
    try {
        return JSON.parse(container.dataset.config ?? '') as FieldConfig;
    } catch {
        return null;
    }
}

/**
 * Mounts the picker on every taxonomy field of the content form (`.js-masilia-taxonomy-field`, drawn by masilia_taxonomy.html.twig): the
 * hidden select next to the mount point stays the value of the form.
 */
function mount(): void {
    const client = (window as unknown as { ReactDOMClient?: ReactDomClient }).ReactDOMClient;
    if (client === undefined) {
        return;
    }
    document.querySelectorAll<HTMLElement>('.js-masilia-taxonomy-field').forEach((field) => {
        const select = field.querySelector<HTMLSelectElement>('select');
        const ui = field.querySelector<HTMLElement>('.masilia-taxonomy-field__ui');
        const given = config(field);
        if (select === null || ui === null || given === null || field.dataset.mounted === 'true') {
            return;
        }
        field.dataset.mounted = 'true';
        client.createRoot(ui).render(<StrictMode><FieldApp config={given} select={select} /></StrictMode>);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
