/**
 * An identifier from a name: lower case, no accents, letters and digits separated by single dashes, at most 100 characters (the form of the
 * identifiers of the entries). The same function fills the identifier of the entry form and of the "Add an entry" button.
 */
export const slugify = (name) => name.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 100);
