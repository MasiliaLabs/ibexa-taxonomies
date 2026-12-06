/** An entry of a taxonomy, as the JSON API gives it. */
export interface EntryDto {
    id: number;
    identifier: string;
    names: Record<string, string>;
    mainLanguage: string;
    parentId: number | null;
    level: number;
    icon: string | null;
    color: string | null;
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
    mainLanguage: string;
    languages: LanguageDto[];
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
}
