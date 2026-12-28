export const clientLevelOrder = [
    { name: 'Client', nested: false },
    { name: 'Client Admin', nested: true },
    { name: 'Client Coordinator', nested: true },
    { name: 'Client Viewer', nested: true },
    { name: 'Client Coordinator / PM', nested: true },
    { name: 'Client Approver / Admin', nested: true },
    { name: 'Client Manager', nested: false },
    { name: 'Client Administrator', nested: false },
    { name: 'Client View', nested: true },
] as const;

const clientLevelNames = new Set<string>(clientLevelOrder.map((level) => level.name));

export type LevelMenuEntry<T> = {
    item: T;
    nested: boolean;
    caption: string | null;
};

type LevelNode = {
    id?: number;
    name: string;
    description?: string | null;
    parent_id?: number | null;
    parent_name?: string | null;
};

export function clientLevelEntries<T extends { name: string }>(
    levels: T[],
    query = '',
): Array<LevelMenuEntry<T>> {
    return levelMenuEntries(levels, query);
}

export function levelMenuEntries<T extends LevelNode>(
    levels: T[],
    query = '',
): Array<LevelMenuEntry<T>> {
    const storedParents = levels.some((level) => level.parent_id != null);

    if (!storedParents) {
        return namedClientEntries(levels, query);
    }

    const term = query.trim().toLowerCase();
    const matches = (name: string, description?: string | null) =>
        term === '' ||
        name.toLowerCase().includes(term) ||
        (description ?? '').toLowerCase().includes(term);
    const byId = new Map(levels.filter((level) => level.id != null).map((level) => [level.id as number, level]));
    const children = new Map<number, T[]>();
    const roots: T[] = [];

    for (const level of levels) {
        if (level.parent_id != null && byId.has(level.parent_id)) {
            children.set(level.parent_id, [...(children.get(level.parent_id) ?? []), level]);
        } else {
            roots.push(level);
        }
    }

    const entries: Array<LevelMenuEntry<T>> = [];

    for (const root of roots) {
        const kids = root.id == null ? [] : (children.get(root.id) ?? []);
        const rootHit = matches(root.name, root.description);
        const kidHits = kids.filter((child) => matches(child.name, child.description));

        if (!rootHit && kidHits.length === 0) {
            continue;
        }

        entries.push({
            item: root,
            nested: false,
            caption: kids.length > 0 || clientLevelNames.has(root.name) ? 'Category' : null,
        });

        for (const child of term === '' || rootHit ? kids.filter((kid) => term === '' || matches(kid.name, kid.description) || rootHit) : kidHits) {
            if (term !== '' && !matches(child.name, child.description)) {
                continue;
            }

            entries.push({
                item: child,
                nested: true,
                caption: `Subcategory of ${child.parent_name || root.name}`,
            });
        }
    }

    return entries;
}

function namedClientEntries<T extends { name: string; description?: string | null }>(
    levels: T[],
    query: string,
): Array<LevelMenuEntry<T>> {
    const term = query.trim().toLowerCase();
    const matches = (name: string, description?: string | null) =>
        term === '' ||
        name.toLowerCase().includes(term) ||
        (description ?? '').toLowerCase().includes(term);
    const byName = new Map(levels.map((level) => [level.name, level]));
    const clientItems = clientLevelOrder.flatMap((entry) => {
        const item = byName.get(entry.name);

        if (!item) {
            return [];
        }

        const childMatches = entry.name === 'Client' && byName.has('Client View') && matches('Client View');

        if (!matches(entry.name, item.description) && !childMatches) {
            return [];
        }

        return [{
            item,
            nested: entry.nested,
            caption: entry.nested ? 'Subcategory of Client' : 'Category',
        }];
    });
    const entries: Array<LevelMenuEntry<T>> = [];
    let placed = false;

    for (const level of levels) {
        if (clientLevelNames.has(level.name)) {
            if (!placed) {
                entries.push(...clientItems);
                placed = true;
            }

            continue;
        }

        if (matches(level.name, level.description)) {
            entries.push({ item: level, nested: false, caption: null });
        }
    }

    if (!placed) {
        entries.push(...clientItems);
    }

    return entries;
}
