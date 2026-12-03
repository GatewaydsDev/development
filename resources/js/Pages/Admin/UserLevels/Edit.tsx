import LevelForm from '@/Pages/Admin/UserLevels/Partials/LevelForm';

type Permission = {
    key: string;
    name: string;
    group: string;
    description: string;
    locked?: boolean;
};

type LevelInput = {
    uuid: string;
    name: string;
    kind: 'category' | 'subcategory';
    parent_uuid: string;
    permission_mode: 'default' | 'override';
    grant_mobile: boolean;
    permissions: Record<string, boolean>;
};

export default function Edit({
    level,
    categories,
    permissions,
}: {
    level: LevelInput;
    categories: Array<{ uuid: string; name: string }>;
    permissions: Permission[];
}) {
    return (
        <LevelForm
            title={`Update ${level.name}`}
            description="Change the category, move a subcategory, or switch between default permissions and an override."
            action={route('admin.user-levels.update', level.uuid)}
            method="patch"
            level={level}
            categories={categories}
            permissions={permissions}
        />
    );
}
