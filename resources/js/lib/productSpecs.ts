export function isScifHollowMetalDoor(name?: string | null): boolean {
    return (name ?? '').trim().toLowerCase() === 'scif compliant hollow metal doors';
}

export function stcRatingLabel(value?: string | null): string {
    const text = value?.trim() ?? '';

    if (text === '') {
        return '';
    }

    return /^stc\b/i.test(text) ? text : `STC ${text}`;
}
