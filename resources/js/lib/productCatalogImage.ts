export type ProductCatalogImage = {
    src: string;
    alt: string;
};

type CatalogNames = {
    category?: string | null;
    subcategory?: string | null;
    manufacturer?: string | null;
};

function normalize(value?: string | null): string {
    return (value ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
}

function drawing(file: string): string {
    return `/images/products/${file}`;
}

/**
 * Picture for a category, subcategory, and manufacturer together.
 * Returns nothing until all three are chosen and a drawing matches.
 */
export function productCatalogImage(
    names: CatalogNames,
): ProductCatalogImage | null {
    const category = normalize(names.category);
    const subcategory = normalize(names.subcategory);
    const manufacturer = normalize(names.manufacturer);

    if (category === '' || subcategory === '' || manufacturer === '') {
        return null;
    }

    const file = imageFile(category, subcategory, manufacturer);

    if (!file) {
        return null;
    }

    const label = [names.manufacturer, names.subcategory, names.category]
        .map((value) => (value ?? '').trim())
        .filter((value) => value !== '')
        .join(' · ');

    return {
        src: drawing(file),
        alt: label,
    };
}

function imageFile(
    category: string,
    subcategory: string,
    manufacturer: string,
): string | null {
    const subject = `${category} ${subcategory}`;

    if (subject.includes('scif')) {
        return 'scif.svg';
    }

    if (subject.includes('acoustical') || subject.includes('acoustic')) {
        return 'acoustic.svg';
    }

    if (subject.includes('bullet')) {
        return 'bullet.svg';
    }

    if (subject.includes('forced entry') || subject.includes('forced-entry')) {
        return 'forced-entry.svg';
    }

    if (subject.includes('blast') || subject.includes('pressure')) {
        return 'blast.svg';
    }

    if (
        subject.includes('radio frequency') ||
        subject.includes(' rf') ||
        subject.startsWith('rf ')
    ) {
        return 'rf.svg';
    }

    if (subject.includes('storefront')) {
        return 'storefront.svg';
    }

    if (subject.includes('grille')) {
        return 'grille.svg';
    }

    if (subject.includes('overhead')) {
        return 'overhead.svg';
    }

    if (subject.includes('high speed') || subject.includes('high-speed')) {
        return 'high-speed.svg';
    }

    if (subject.includes('rolling')) {
        return 'rolling-steel.svg';
    }

    if (subject.includes('dock')) {
        return 'dock.svg';
    }

    if (subject.includes('bollard')) {
        return 'bollards.svg';
    }

    if (subject.includes('partition')) {
        return 'partitions.svg';
    }

    if (subject.includes('hurricane') || subject.includes('tornado')) {
        return 'hurricane.svg';
    }

    if (subject.includes('oversized')) {
        return 'oversized.svg';
    }

    if (
        (subject.includes('lock') || subject.includes('705')) &&
        manufacturer.includes('lockmaster')
    ) {
        return 'lkm10k.svg';
    }

    if (
        subject.includes('lock') ||
        subject.includes('705') ||
        manufacturer.includes('kaba')
    ) {
        return 'kaba-mas-x10.svg';
    }

    if (subject.includes('hollow metal')) {
        return 'hollow-metal.svg';
    }

    return null;
}
