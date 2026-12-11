import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';

/**
 * Draws its children in the body of the page. The tree sits in a column of the admin that scrolls and has its own stacking context: a dialog
 * drawn inside it would be cut off and painted under the page. (React context goes through a portal: the dialog still has the texts.)
 */
export function Portal({ children }: { children: ReactNode }): React.ReactPortal {
    return createPortal(children, document.body);
}
