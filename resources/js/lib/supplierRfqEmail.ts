export type RfqProject = {
    id: string;
    name: string;
    location: string;
    spec: string;
    scope: string;
    ratings: string;
    notes: string;
};

export type OpeningPerformance = {
    opening_type?: string | null;
    quantity?: string | number | null;
    fire_requirement?: string | null;
    ballistic_requirement?: string | null;
    scheduled_thickness?: string | null;
};

export type RfqDraft = {
    supplierCompany: string;
    supplierContact: string;
    supplierEmail: string;
    referralName: string;
    referralCompany: string;
    categories: string;
    exclusions: string[];
    customExclusion: string;
    writtenExclusions: string;
    projects: RfqProject[];
    pricingDate: string;
    responseDate: string;
    senderName: string;
    senderTitle: string;
    senderPhone: string;
    senderEmail: string;
    companyName: string;
};

export const RFQ_EXCLUSIONS = ['Finish Hardware', 'Installation', 'Access Control', 'Glazing/Lites'] as const;

export function emptyRfqProject(id: string): RfqProject {
    return { id, name: '', location: '', spec: '', scope: '', ratings: '', notes: '' };
}

function clean(value: string): string {
    return value.replace(/\s+/g, ' ').trim();
}

function joinList(items: string[]): string {
    if (items.length <= 1) {
        return items[0] ?? '';
    }

    if (items.length === 2) {
        return `${items[0]} and ${items[1]}`;
    }

    return `${items.slice(0, -1).join(', ')}, and ${items[items.length - 1]}`;
}

export function longDate(value: string): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value.trim());

    if (!match) {
        return clean(value);
    }

    const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));

    return date.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
}

function subjectProjects(projects: RfqProject[]): string {
    const names = projects.map((project) => clean(project.name)).filter(Boolean);

    if (names.length === 0) {
        return 'Active projects';
    }

    if (names.length === 1) {
        return names[0];
    }

    if (names.length === 2) {
        return `${names[0]} & ${names[1]}`;
    }

    return `${names[0]} & ${names[1]} + ${names.length - 2} More`;
}

function greetingName(draft: RfqDraft): string {
    const contact = clean(draft.supplierContact);
    const company = clean(draft.supplierCompany);

    if (contact) {
        return contact;
    }

    return company ? `${company} Sales Team` : 'Sales Team';
}

function referralSentence(draft: RfqDraft): string {
    const name = clean(draft.referralName);
    const company = clean(draft.referralCompany);

    if (!name && !company) {
        return '';
    }

    if (name && company) {
        return `${name} at ${company} recommended we contact you. `;
    }

    return `${name || company} recommended we contact you. `;
}

function companyName(draft: RfqDraft): string {
    return clean(draft.companyName) || 'Gateway Door Systems LLC';
}

function excludedItems(draft: RfqDraft): string[] {
    const seen = new Set<string>();

    return [...draft.exclusions, draft.customExclusion]
        .map(clean)
        .filter((item) => {
            const key = item.toLowerCase();

            if (!item || seen.has(key)) {
                return false;
            }

            seen.add(key);

            return true;
        });
}

function projectBlock(project: RfqProject, index: number): string {
    const name = clean(project.name) || 'Untitled project';
    const location = clean(project.location);
    const spec = clean(project.spec);
    const lines = [`${index + 1}. ${name}${location ? ` – ${location}` : ''}${spec ? ` (${spec})` : ''}`];
    const scope = clean(project.scope);
    const ratings = clean(project.ratings);
    const notes = clean(project.notes);

    if (scope) {
        lines.push(`- Scope & Quantities: ${scope}`);
    }

    if (ratings) {
        lines.push(`- Ratings & thickness: ${ratings}`);
    }

    if (notes) {
        lines.push(`- Quoting Notes: ${notes}`);
    }

    return lines.join('\n');
}

function openingQuantity(opening: OpeningPerformance): number {
    const quantity = Number(opening.quantity);

    return Number.isFinite(quantity) && quantity > 0 ? quantity : 1;
}

function openingKind(type: string | null | undefined): string {
    const value = (type ?? '').toLowerCase();

    if (value.includes('window')) {
        return 'window';
    }

    if (value.includes('frame')) {
        return 'frame';
    }

    return 'door';
}

function countLabel(count: number, noun: string): string {
    const amount = Number.isInteger(count) ? String(count) : String(Math.round(count * 100) / 100);

    return `${amount} ${noun}${count === 1 ? '' : 's'}`;
}

export function performanceSummary(openings: OpeningPerformance[]): string {
    const groups = new Map<string, { count: number; noun: string; fire: string; ballistic: string; thickness: string }>();

    openings.forEach((opening) => {
        const noun = openingKind(opening.opening_type);
        const fire = clean(opening.fire_requirement ?? '');
        const ballistic = clean(opening.ballistic_requirement ?? '');
        const thickness = clean(opening.scheduled_thickness ?? '');
        const key = [noun, fire, ballistic, thickness].join('|');
        const current = groups.get(key) ?? { count: 0, noun, fire, ballistic, thickness };

        current.count += openingQuantity(opening);
        groups.set(key, current);
    });

    return [...groups.values()].map((group) => {
        const label = countLabel(group.count, group.noun);
        const parts = [label];

        if (group.fire) {
            parts.push(`rated ${group.fire}`);
        }

        if (group.ballistic) {
            parts.push(`bullet-resistant ${group.ballistic}`);
        }

        if (group.thickness) {
            parts.push(`${group.thickness} thick`);
        }

        return parts.join(', ');
    }).join('; ');
}

function installationSentence(items: string[], company: string, written: string): string {
    if (written.trim() !== '') {
        return written.trim();
    }

    if (items.length === 0) {
        return `${company} will handle installation.`;
    }

    const verb = items.length === 1 ? 'is' : 'are';

    return `${company} will handle installation, and ${joinList(items)} ${verb} being sourced separately.`;
}

function closing(draft: RfqDraft): string {
    const intro = 'Please let us know which door schedules, architectural drawings, or specifications you need from us to prepare a formal quotation.';
    const target = longDate(draft.pricingDate);
    const response = longDate(draft.responseDate);

    if (target && response) {
        return `${intro} Our subcontractor pricing target is ${target}, so an indication of your availability and quote turnaround time by ${response} would be greatly appreciated.`;
    }

    if (target) {
        return `${intro} Our subcontractor pricing target is ${target}.`;
    }

    if (response) {
        return `${intro} An indication of your availability and quote turnaround time by ${response} would be greatly appreciated.`;
    }

    return intro;
}

function signature(draft: RfqDraft): string {
    const contact = [clean(draft.senderPhone), clean(draft.senderEmail)].filter(Boolean).join(' | ');

    return [clean(draft.senderName), clean(draft.senderTitle), companyName(draft), contact].filter(Boolean).join('\n');
}

function sites(projects: RfqProject[]): string {
    const places = [...new Set(projects.map((project) => clean(project.location)).filter(Boolean))];

    return places.length > 0 ? ` (${places.join('; ')})` : '';
}

export function buildSupplierRfq(draft: RfqDraft): { subject: string; body: string } {
    const company = companyName(draft);
    const count = Math.max(draft.projects.length, 1);
    const categories = clean(draft.categories) || 'conventional hollow-metal doors, frames, and wood doors';
    const blocks = (draft.projects.length > 0 ? draft.projects : [emptyRfqProject('project')])
        .map((project, index) => projectBlock(project, index))
        .join('\n\n');

    const body = [
        `Dear ${greetingName(draft)},`,
        '',
        `${referralSentence(draft)}${company} is a Pennsylvania-based commercial and specialty door supply and installation contractor. We are looking to establish a long-term purchasing relationship for ${categories}.`,
        '',
        `We currently have ${count} active project${count === 1 ? '' : 's'} requiring material-only pricing:`,
        '',
        blocks,
        '',
        installationSentence(excludedItems(draft), company, draft.writtenExclusions ?? ''),
        '',
        'To help us finalize our bid, could you please confirm and provide the following:',
        '- Availability & Pricing: Confirmation that you can support these quantities along with contractor material-only pricing.',
        `- Logistics: Estimated freight to the respective site(s)${sites(draft.projects)} and current manufacturing lead times.`,
        '- Account Setup: Your standard account application and payment terms for new commercial contractors.',
        '',
        closing(draft),
        '',
        'Thank you for your time, and we look forward to working with you.',
        '',
        'Best regards,',
        '',
        signature(draft),
    ].join('\n');

    return {
        subject: `Material-Only Quote Request: ${subjectProjects(draft.projects)} – ${company}`,
        body,
    };
}

export function plainEmail(html: string, values: Record<string, string> = {}): string {
    const text = html
        .replace(/<\s*br\s*\/?>/gi, '\n')
        .replace(/<\/\s*p\s*>/gi, '\n\n')
        .replace(/<\/\s*li\s*>/gi, '\n')
        .replace(/<\s*li[^>]*>/gi, '- ')
        .replace(/<[^>]+>/g, '')
        .replace(/&nbsp;/g, ' ')
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&#39;|&apos;/g, "'")
        .replace(/&quot;/g, '"')
        .replace(/[ \t]+\n/g, '\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();

    return text.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (_, key: string) => values[key] ?? '');
}
