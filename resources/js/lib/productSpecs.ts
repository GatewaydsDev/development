export function isScifHollowMetalDoor(name?: string | null): boolean {
    return (name ?? '').trim().toLowerCase() === 'scif compliant hollow metal doors';
}

export function isScifConfigurationDoor(name?: string | null): boolean {
    const normalized = (name ?? '').trim().toLowerCase();

    return (
        normalized === 'scif compliant hollow metal doors' ||
        normalized === 'scif compliant wood veneer doors'
    );
}

export function stcRatingLabel(value?: string | null): string {
    const text = value?.trim() ?? '';

    if (text === '') {
        return '';
    }

    return /^stc\b/i.test(text) ? text : `STC ${text}`;
}
