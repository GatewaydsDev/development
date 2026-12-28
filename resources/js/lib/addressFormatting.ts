export type AddressParts = {
    address_line_1?: string | null;
    address_line_2?: string | null;
    city?: string | null;
    state?: string | null;
    postal_code?: string | null;
    country?: string | null;
};

const US_COUNTRIES = new Set(['united states', 'united states of america', 'usa', 'us']);

function clean(value: string | null | undefined): string {
    return (value ?? '').trim();
}

export function houseNumberFirst(line: string): string {
    const value = clean(line);

    if (value === '') {
        return '';
    }

    const reversed = value.match(/^(.+?),\s*(\d+[A-Za-z]?(?:-\d+[A-Za-z]?)?)$/);

    if (reversed) {
        return `${reversed[2]} ${reversed[1].trim()}`;
    }

    return value;
}

export function formatAddress(parts: AddressParts): string {
    const street = [houseNumberFirst(clean(parts.address_line_1)), clean(parts.address_line_2)].filter(Boolean).join(', ');
    const region = [clean(parts.state), clean(parts.postal_code)].filter(Boolean).join(' ');
    const locality = [clean(parts.city), region].filter(Boolean).join(', ');
    const formatted = [street, locality].filter(Boolean).join(', ');
    const country = clean(parts.country);

    if (country !== '' && !US_COUNTRIES.has(country.toLowerCase())) {
        return [formatted, country].filter(Boolean).join(', ');
    }

    return formatted;
}
