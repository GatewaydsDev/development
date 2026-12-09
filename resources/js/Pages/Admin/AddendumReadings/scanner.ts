export type Scanner = {
    title: string;
    listTitle: string;
    listDescription: string;
    documentLabel: string;
    documentHint: string;
    accept: string;
    readHint: string;
    crops: boolean;
    requiresLink?: boolean;
    keywordGroups: { label: string; words: string[] }[];
    defaultKeywords?: string[];
    routes: {
        index: string;
        create: string;
        store: string;
        show: string;
        edit: string;
        update: string;
        destroy: string;
        document: string;
        page: string;
        crop: string;
        savedKeywords: string;
        links: string;
        search: string;
    };
};
