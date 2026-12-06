/** An entry of a taxonomy, as the JSON API gives it. */
export interface EntryDto {
    id: number;
    /** The content item of the entry (null: an entry that has none yet) */
    contentId: number | null;
    identifier: string;
    names: Record<string, string>;
    mainLanguage: string;
    parentId: number | null;
    level: number;
    icon: string | null;
    color: string | null;
    descriptions: Record<string, string>;
    /** The image content of the entry, with its name */
    imageContentId: number | null;
    imageName: string | null;
    /** How many contents (published) use this entry */
    usages: number;
}

export interface LanguageDto {
    code: string;
    name: string;
}

export interface TaxonomyData {
    taxonomy: string;
    label: string;
    canManage: boolean;
    /** The standard Ibexa create form of the taxonomy, and the edit form (the id in it is 0, see rows.ts) */
    newUrl: string;
    editUrl: string;
    mainLanguage: string;
    languages: LanguageDto[];
    canAssign: boolean;
    /** The taxonomy fields that take this taxonomy, with the content types that have them */
    fields: Array<{ identifier: string; types: string[] }>;
    /** In tree order: a parent comes before its children */
    entries: EntryDto[];
}

export interface ContentDto {
    id: number;
    name: string;
    url: string | null;
}

export interface ContentsDto {
    total: number;
    items: ContentDto[];
}

/** What the form of an entry sends. */
export interface EntryInput {
    identifier: string;
    names: Record<string, string>;
    mainLanguage: string;
    parentId: number | null;
    icon: string;
    color: string;
    descriptions: Record<string, string>;
    /** 0 takes the image off */
    imageContentId: number;
}

/** What a bulk assignment answers: the contents changed, and why each other one was left alone (by content id). */
export interface AssignResult {
    done: number[];
    skipped: Record<string, string>;
}
