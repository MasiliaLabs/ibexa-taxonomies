/** One entry as the tree API of the bundle gives it (see TreeApi). */
export interface NodeDto {
    /** The id of the entry: the id of its content */
    id: number;
    identifier: string;
    /** The name in the language of the tree (the main language of the entry when it has no name in it) */
    name: string;
    names: Record<string, string>;
    mainLanguage: string;
    parentId: number | null;
    level: number;
    hidden: boolean;
    childCount: number;
    /** The main location of its content: what the native forms are opened with */
    locationId: number | null;
    /** Only in a search: the names of the ancestors, root first */
    path?: string[];
}

export interface RootData {
    /** The folder that holds the entries: where an entry without parent is created */
    folder: { contentId: number; locationId: number } | null;
    nodes: NodeDto[];
    canManage: boolean;
    deleteLimit: number;
    /** The sites of the taxonomy that the user may read (empty for a taxonomy without sites) */
    sites: SiteOption[];
}

/** A site the tree can show the entries of. */
export interface SiteOption {
    scope: string;
    label: string;
}

export interface ChildrenData {
    nodes: NodeDto[];
    total: number;
}

export interface SubtreeData {
    /** The children by parent id ("root": the top level) */
    levels: Record<string, NodeDto[]>;
}

export interface BulkResult {
    done: number[];
    skipped: Record<string, string>;
}

/** What the page that carries the tree gives the script. */
export interface TreeConfig {
    /** The address of the tree API, without a trailing slash */
    api: string;
    taxonomy: string;
    /** The site of the page (null on the folder of the taxonomy): the tree opens on it */
    scope?: string | null;
    label: string;
    /** The entry the page shows (0: none, the folder) */
    current: number;
    /** The language of the names */
    language: string;
    languages: { code: string; name: string }[];
    /** Addresses with placeholders for the ids, see `fill` */
    viewUrl: string;
    createUrl: string;
    /** The content type of an entry (for the create form) */
    contentType: string;
}
