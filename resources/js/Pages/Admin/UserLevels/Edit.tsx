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

type ChildLevel = {
    uuid: string;
    name: string;
    users_count: number;
    permission_mode: 'default' | 'override' | 'none';
    created_on?: string | null;
};

export default function Edit({
    level,
    categories,
    permissions,
    clientDenied = [],
    children = [],
}: {
    level: LevelInput;
    categories: Array<{ uuid: string; name: string }>;
    permissions: Permission[];
    clientDenied?: string[];
    children?: ChildLevel[];
}) {
    return (
        <LevelForm
            title={`Update ${level.name}`}
            description={
                level.kind === 'category'
                    ? 'Change this category, add a subcategory under it, or switch between default permissions and an override.'
                    : 'Move this subcategory, or switch between default permissions and an override.'
            }
            action={route('admin.user-levels.update', level.uuid)}
            method="patch"
            level={level}
            categories={categories}
            permissions={permissions}
            clientDenied={clientDenied}
            children={children}
        />
    );
}
