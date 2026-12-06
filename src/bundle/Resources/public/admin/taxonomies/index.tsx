import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { TaxonomiesApp } from './TaxonomiesApp';

const ROOT_ID = 'masilia-taxonomies-root';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
}

/** The configuration of the content picker, which the page gives as JSON. */
function udwConfig(text: string | undefined): Record<string, unknown> {
    try {
        const parsed: unknown = text === undefined ? {} : JSON.parse(text);

        return typeof parsed === 'object' && parsed !== null ? (parsed as Record<string, unknown>) : {};
    } catch {
        return {};
    }
}

/** Ibexa loads the React DOM client API as the global `ReactDOMClient` (react-dom-load); never import `react-dom/client`. */
function mount(): void {
    const client = (window as unknown as { ReactDOMClient?: ReactDomClient }).ReactDOMClient;
    const container = document.getElementById(ROOT_ID);
    if (client === undefined || container === null || container.dataset.api === undefined) {
        return;
    }

    client.createRoot(container).render(
        <StrictMode>
            <TaxonomiesApp dataUrl={container.dataset.api} udw={udwConfig(container.dataset.udw)} />
        </StrictMode>,
    );
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
