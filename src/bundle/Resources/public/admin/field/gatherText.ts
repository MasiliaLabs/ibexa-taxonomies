/** What the editor has written in the content form: the DOM of Ibexa's own form is read here, in a module that is not a component. */

/** The text of an HTML or XML value (a rich text keeps its markup in the hidden textarea), without the tags. */
function plain(value: string): string {
    return value.trim().startsWith('<') ? new DOMParser().parseFromString(value, 'text/html').body.textContent ?? '' : value;
}

/**
 * What the editor has written so far in the content form: the text fields of the types in `fieldTypes` (`ibexa-field-edit--<type>`), or,
 * when the form marks none, every text input, textarea and rich text of the form but the taxonomy fields themselves.
 */
export function gatherText(select: HTMLSelectElement, fieldTypes: readonly string[]): string {
    const scope: ParentNode = select.closest('form') ?? document;
    const read = (nodes: Iterable<Element>): string[] => {
        const parts: string[] = [];
        for (const node of nodes) {
            if (node.closest('.js-masilia-taxonomy-field') !== null) {
                continue;
            }
            const editable = node instanceof HTMLElement && node.isContentEditable ? node.innerText : null;
            const value = editable ?? (node instanceof HTMLInputElement || node instanceof HTMLTextAreaElement ? plain(node.value) : '');
            if (value.trim() !== '') {
                parts.push(value.trim());
            }
        }

        return parts;
    };
    const fields = [...scope.querySelectorAll('[class*="ibexa-field-edit--"]')].filter((node) => fieldTypes.some((type) => node.classList.contains(`ibexa-field-edit--${type}`)));
    const inside = (nodes: Element[]): Element[] => nodes.flatMap((node) => [...node.querySelectorAll('input[type="text"], textarea, [contenteditable="true"]')]);
    const found = read(inside(fields));

    // a rich text is read twice (its editable and its hidden XML): each text once
    return [...new Set(found.length > 0 ? found : read(scope.querySelectorAll('input[type="text"]:not([name*="token"]), textarea, [contenteditable="true"]')))].join('\n');
}
