export type DoorSpecSection = {
    key: string;
    title: string;
    body: string;
};

export const DOOR_SPEC_SECTIONS: DoorSpecSection[] = [];

export function doorSpecSections(
    saved?: DoorSpecSection[] | null,
): DoorSpecSection[] {
    const byKey = new Map(
        (saved ?? [])
            .filter((section) => section?.key)
            .map((section) => [section.key, section]),
    );

    const known = DOOR_SPEC_SECTIONS.map((section) => {
        const existing = byKey.get(section.key);

        if (!existing) {
            return { ...section };
        }

        return {
            key: section.key,
            title: existing.title?.trim() || section.title,
            body: existing.body ?? '',
        };
    });

    const extras = (saved ?? []).filter(
        (section) =>
            section?.key &&
            section.key !== 'configurations' &&
            section.key !== 'frame' &&
            section.key !== 'door_panel' &&
            section.key !== 'custom_finishes' &&
            section.key !== 'standard_hinge' &&
            section.key !== 'sound_seal' &&
            section.key !== 'vision_lights' &&
            section.key !== 'thresholds' &&
            !DOOR_SPEC_SECTIONS.some((item) => item.key === section.key),
    );

    return [...known, ...extras];
}
