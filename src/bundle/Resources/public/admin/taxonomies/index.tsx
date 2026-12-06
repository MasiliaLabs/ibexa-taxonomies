import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { TaxonomiesApp } from './TaxonomiesApp';

const ROOT_ID = 'masilia-taxonomies-root';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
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
            <TaxonomiesApp dataUrl={container.dataset.api} />
        </StrictMode>,
    );
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
