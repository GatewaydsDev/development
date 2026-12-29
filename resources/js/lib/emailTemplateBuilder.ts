export type EmailSectionType =
    | 'header'
    | 'company'
    | 'text'
    | 'columns'
    | 'fields'
    | 'cta'
    | 'footer';

export type EmailSectionPadding = 'compact' | 'normal' | 'spacious';
export type EmailSectionAlign = 'left' | 'center' | 'right';

export type EmailSectionStyle = {
    backgroundColor: string;
    backgroundImage: string;
    padding: EmailSectionPadding;
    rounded: boolean;
    bordered: boolean;
    align: EmailSectionAlign;
    textColor: string;
};

export type EmailSection = {
    id: string;
    type: EmailSectionType;
    style: EmailSectionStyle;
    heading: string;
    body: string;
    leftTitle: string;
    leftBody: string;
    rightTitle: string;
    rightBody: string;
    buttonLabel: string;
    buttonUrl: string;
    buttonColor: string;
    logoUrl: string;
    fields: { key: string; label: string }[];
};

export type CompanyBrand = {
    name: string;
    address: string;
    phone: string;
    email: string;
    website: string;
    logo_url: string;
    license: string;
    cage: string;
};

export const EMAIL_BRAND_PRESETS = ['#047857', '#065f46', '#ecfdf5', '#ffffff', '#111827', '#f8fafc'];

export const EMAIL_SECTION_LABELS: Record<EmailSectionType, string> = {
    header: 'Header banner',
    company: 'Company info',
    text: 'Intro / text',
    columns: 'Two-column details',
    fields: 'Merge field list',
    cta: 'Call to action',
    footer: 'Footer / disclaimer',
};

const PADDING: Record<EmailSectionPadding, string> = {
    compact: '12px 16px',
    normal: '20px 24px',
    spacious: '32px 28px',
};

export function newSectionId(): string {
    return `sec_${Math.random().toString(36).slice(2, 10)}`;
}

export function defaultSectionStyle(type: EmailSectionType): EmailSectionStyle {
    if (type === 'header') {
        return {
            backgroundColor: '#047857',
            backgroundImage: '',
            padding: 'normal',
            rounded: false,
            bordered: false,
            align: 'left',
            textColor: '#ffffff',
        };
    }

    if (type === 'footer') {
        return {
            backgroundColor: '#f8fafc',
            backgroundImage: '',
            padding: 'compact',
            rounded: false,
            bordered: false,
            align: 'left',
            textColor: '#334155',
        };
    }

    if (type === 'cta') {
        return {
            backgroundColor: '#ffffff',
            backgroundImage: '',
            padding: 'normal',
            rounded: false,
            bordered: false,
            align: 'center',
            textColor: '#111827',
        };
    }

    return {
        backgroundColor: '#ffffff',
        backgroundImage: '',
        padding: 'normal',
        rounded: false,
        bordered: false,
        align: 'left',
        textColor: '#111827',
    };
}

export function createSection(type: EmailSectionType, brand?: CompanyBrand): EmailSection {
    const section: EmailSection = {
        id: newSectionId(),
        type,
        style: defaultSectionStyle(type),
        heading: '',
        body: '',
        leftTitle: '',
        leftBody: '',
        rightTitle: '',
        rightBody: '',
        buttonLabel: 'View details',
        buttonUrl: '{{company_website}}',
        buttonColor: '#047857',
        logoUrl: brand?.logo_url ?? '',
        fields: [],
    };

    if (type === 'header') {
        section.heading = brand?.name || '{{company_name}}';
        section.body = '{{project_name}}';
    }

    if (type === 'company') {
        section.heading = '{{company_name}}';
        section.body = companyInfoHtml(brand);
    }

    if (type === 'text') {
        section.body = '<p>Hello {{contact_first_name}},</p><p></p>';
    }

    if (type === 'columns') {
        section.leftTitle = 'Project';
        section.leftBody = '{{project_name}}<br>{{project_number}}<br>{{project_address}}';
        section.rightTitle = 'Due date';
        section.rightBody = '{{response_due_date}}';
    }

    if (type === 'fields') {
        section.heading = 'Details';
        section.fields = [
            { key: 'project_name', label: 'Project' },
            { key: 'rfq_number', label: 'RFQ number' },
            { key: 'response_due_date', label: 'Response due date' },
        ];
    }

    if (type === 'cta') {
        section.heading = 'Please review and reply';
        section.buttonLabel = 'Reply with pricing';
    }

    if (type === 'footer') {
        section.body = footerHtml(brand);
    }

    return section;
}

export function companyInfoHtml(brand?: CompanyBrand): string {
    const lines = [
        brand?.address ? '{{company_address}}' : '{{company_address}}',
        '{{company_phone}}',
        '{{company_email}}',
        '{{company_website}}',
    ];

    if (brand?.license) {
        lines.push(`License: ${escapeHtml(brand.license)}`);
    }

    if (brand?.cage) {
        lines.push(`CAGE: ${escapeHtml(brand.cage)}`);
    }

    return lines.map((line) => `<p style="margin:0 0 4px 0;">${line}</p>`).join('');
}

export function footerHtml(brand?: CompanyBrand): string {
    const name = brand?.name ? escapeHtml(brand.name) : '{{company_name}}';

    return [
        `<p style="margin:0 0 6px 0;"><strong>${name}</strong></p>`,
        '<p style="margin:0 0 6px 0;">{{company_address}} · {{company_phone}} · {{company_email}}</p>',
        '<p style="margin:0 0 6px 0;">This message may contain confidential information, including project details under NDA. If you received it in error, please notify the sender.</p>',
        '<p style="margin:0;">If you no longer wish to receive these emails, reply and ask to be removed. <a href="{{company_website}}" style="color:#047857;">{{company_website}}</a></p>',
    ].join('');
}

export function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function sectionMarker(section: EmailSection): string {
    return encodeURIComponent(JSON.stringify(section));
}

function cellStyle(section: EmailSection): string {
    const radius = section.style.rounded ? '12px' : '0';
    const border = section.style.bordered ? '1px solid #d1d5db' : '0';
    const image = section.style.backgroundImage.trim();
    const background = image !== ''
        ? `background-color:${section.style.backgroundColor};background-image:url('${escapeHtml(image)}');background-repeat:no-repeat;background-size:cover;background-position:center;`
        : `background-color:${section.style.backgroundColor};`;

    return [
        background,
        `padding:${PADDING[section.style.padding]};`,
        `text-align:${section.style.align};`,
        `color:${section.style.textColor};`,
        `border:${border};`,
        `border-radius:${radius};`,
        'font-family:Arial,Helvetica,sans-serif;',
        'font-size:15px;',
        'line-height:1.5;',
    ].join('');
}

function wrapSection(section: EmailSection, inner: string): string {
    return [
        `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" data-gw-section="${sectionMarker(section)}" style="width:100%;border-collapse:collapse;margin:0 0 12px 0;">`,
        '<tr>',
        `<td style="${cellStyle(section)}">`,
        inner,
        '</td>',
        '</tr>',
        '</table>',
    ].join('');
}

function headingHtml(section: EmailSection): string {
    if (section.heading.trim() === '') {
        return '';
    }

    return `<p style="margin:0 0 8px 0;font-size:20px;font-weight:bold;color:${section.style.textColor};">${section.heading}</p>`;
}

export function renderSection(section: EmailSection): string {
    if (section.type === 'header') {
        const logo = section.logoUrl.trim() !== ''
            ? `<img src="${escapeHtml(section.logoUrl)}" alt="" width="160" style="display:block;width:160px;max-width:100%;height:auto;border:0;margin:0 0 12px 0;">`
            : '';

        return wrapSection(section, `${logo}${headingHtml(section)}${section.body}`);
    }

    if (section.type === 'columns') {
        return wrapSection(section, [
            '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">',
            '<tr>',
            `<td width="50%" valign="top" style="width:50%;padding:0 12px 0 0;color:${section.style.textColor};font-family:Arial,Helvetica,sans-serif;">`,
            `<p style="margin:0 0 6px 0;font-weight:bold;">${section.leftTitle}</p>`,
            section.leftBody,
            '</td>',
            `<td width="50%" valign="top" style="width:50%;padding:0 0 0 12px;color:${section.style.textColor};font-family:Arial,Helvetica,sans-serif;">`,
            `<p style="margin:0 0 6px 0;font-weight:bold;">${section.rightTitle}</p>`,
            section.rightBody,
            '</td>',
            '</tr>',
            '</table>',
        ].join(''));
    }

    if (section.type === 'fields') {
        const rows = section.fields.map((field) => (
            `<tr><td style="padding:6px 0;border-bottom:1px solid #e5e7eb;font-family:Arial,Helvetica,sans-serif;color:${section.style.textColor};"><strong>${escapeHtml(field.label)}:</strong> {{${field.key}}}</td></tr>`
        )).join('');

        return wrapSection(section, `${headingHtml(section)}<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">${rows}</table>`);
    }

    if (section.type === 'cta') {
        const button = [
            `<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="${section.style.align}" style="margin:12px auto 0 auto;">`,
            '<tr>',
            `<td style="background-color:${section.buttonColor};border-radius:6px;">`,
            `<a href="${escapeHtml(section.buttonUrl)}" style="display:inline-block;padding:12px 20px;color:#ffffff;text-decoration:none;font-family:Arial,Helvetica,sans-serif;font-weight:bold;">${escapeHtml(section.buttonLabel)}</a>`,
            '</td>',
            '</tr>',
            '</table>',
        ].join('');

        return wrapSection(section, `${headingHtml(section)}${section.body}${button}`);
    }

    return wrapSection(section, `${headingHtml(section)}${section.body}`);
}

export function renderTemplateBody(sections: EmailSection[]): string {
    const inner = sections.map(renderSection).join('');

    return [
        '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;background-color:#f3f4f6;">',
        '<tr><td align="center" style="padding:16px;">',
        '<table role="presentation" width="640" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:640px;border-collapse:collapse;background-color:#ffffff;">',
        `<tr><td>${inner}</td></tr>`,
        '</table>',
        '</td></tr>',
        '</table>',
    ].join('');
}

export function parseTemplateBody(body: string, brand?: CompanyBrand): EmailSection[] {
    const matches = [...body.matchAll(/data-gw-section="([^"]+)"/g)];

    if (matches.length === 0) {
        const section = createSection('text', brand);
        section.body = body.trim() === '' ? section.body : body;

        return [section];
    }

    return matches.flatMap((match) => {
        try {
            const parsed = JSON.parse(decodeURIComponent(match[1])) as EmailSection;

            if (!parsed || typeof parsed !== 'object' || typeof parsed.type !== 'string') {
                return [];
            }

            return [{
                ...createSection(parsed.type, brand),
                ...parsed,
                id: parsed.id || newSectionId(),
                style: { ...defaultSectionStyle(parsed.type), ...(parsed.style ?? {}) },
                fields: Array.isArray(parsed.fields) ? parsed.fields : [],
            }];
        } catch {
            return [];
        }
    });
}

export function starterSections(kind: string, brand?: CompanyBrand): { name: string; category: string; subject: string; sections: EmailSection[] } {
    const header = createSection('header', brand);
    const company = createSection('company', brand);
    const text = createSection('text', brand);
    const columns = createSection('columns', brand);
    const fields = createSection('fields', brand);
    const cta = createSection('cta', brand);
    const footer = createSection('footer', brand);

    if (kind === 'rfq') {
        text.body = '<p>Hello {{contact_first_name}},</p><p>Please send pricing for {{price_request_title}} / {{inquiry_title}}. The RFQ number is {{rfq_number}} and responses are due {{response_due_date}}.</p>';
        cta.buttonLabel = 'Send quote';

        return {
            name: 'Supplier quote request',
            category: 'Supplier quotations',
            subject: 'RFQ {{rfq_number}}: {{price_request_title}}',
            sections: [header, company, text, fields, cta, footer],
        };
    }

    if (kind === 'follow_up') {
        text.body = '<p>Hello {{contact_first_name}},</p><p>I am following up on {{project_name}} ({{project_number}}). Please confirm whether you can meet the due date {{response_due_date}}.</p>';

        return {
            name: 'Bid follow-up',
            category: 'Follow up',
            subject: 'Following up on {{project_name}}',
            sections: [header, text, columns, cta, footer],
        };
    }

    if (kind === 'intro') {
        text.body = '<p>Hello {{contact_first_name}},</p><p>My name is {{current_user_name}} with {{company_name}}. We supply and install commercial doors, frames, and hardware, and I would like to introduce our team to {{company_name}}.</p><p>{{user_email_signature}}</p>';

        return {
            name: 'Client introduction',
            category: 'Introduction',
            subject: 'Introduction from {{company_name}}',
            sections: [header, company, text, footer],
        };
    }

    if (kind === 'schedule') {
        text.body = '<p>Hello {{contact_first_name}},</p><p>Here is a schedule update for {{project_name}} at {{project_address}}.</p>';
        columns.leftTitle = 'Project';
        columns.rightTitle = 'Opening';
        columns.rightBody = '{{opening_label}} · {{opening_type}}';

        return {
            name: 'Project schedule update',
            category: 'Schedule',
            subject: 'Schedule update: {{project_name}}',
            sections: [header, text, columns, footer],
        };
    }

    return {
        name: 'Company letter',
        category: 'General',
        subject: '{{company_name}}',
        sections: [header, company, text, footer],
    };
}

export const SAMPLE_PREVIEW: Record<string, Record<string, string>> = {
    Contacts: {
        contact_first_name: 'Sam',
        contact_last_name: 'Rivera',
        contact_job_title: 'Project manager',
        contact_email: 'sam@example.com',
        contact_phone: '305-555-0142',
    },
    Companies: {
        company_name: 'Acme Supply',
        company_address: '1200 Brickell Ave, Miami, FL 33131',
        company_website: 'https://example.com',
        company_phone: '305-555-0100',
        company_email: 'office@example.com',
    },
    Projects: {
        project_name: 'Riverside Tower',
        project_number: 'P-2041',
        project_address: '88 River Road',
    },
    Contracts: {
        contract_title: 'Door package',
        contract_link: 'https://example.com/sign',
        recipient_name: 'Sam Rivera',
        job_name: 'Riverside Tower',
        job_code: 'P-2041',
        job_customer: 'Acme Supply',
    },
    Leads: {
        lead_contact_name: 'Sam Rivera',
        lead_company: 'Acme Supply',
        lead_job_name: 'Riverside Tower',
        lead_city: 'Miami',
        lead_email: 'sam@example.com',
    },
    Inquiries: {
        inquiry_title: 'Steel door frames',
        price_request_title: 'Main entrance hardware',
        response_due_date: 'Jan 12, 2027',
        rfq_number: 'RFQ-1042',
        due_date: 'Jan 12, 2027',
    },
    Openings: {
        opening_label: 'D-101',
        opening_type: 'Hollow metal door',
    },
    Users: {
        current_user_name: 'Alex Morgan',
        user_title: 'Estimator',
        user_email: 'alex@example.com',
        user_phone: '305-555-0199',
        user_email_signature: 'Alex Morgan<br>Estimator',
    },
};

export function flattenSamplePreview(brand?: CompanyBrand): Record<string, string> {
    const values = Object.values(SAMPLE_PREVIEW).reduce<Record<string, string>>((carry, group) => ({ ...carry, ...group }), {});

    if (brand) {
        values.company_name = brand.name || values.company_name;
        values.company_address = brand.address || values.company_address;
        values.company_phone = brand.phone || values.company_phone;
        values.company_email = brand.email || values.company_email;
        values.company_website = brand.website;
    }

    return values;
}

export function applySamplePreview(html: string, values: Record<string, string>): string {
    return html.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (token, key: string) => {
        const value = values[key.toLowerCase()] ?? values[key];

        return value && value.trim() !== '' ? value : token;
    });
}
