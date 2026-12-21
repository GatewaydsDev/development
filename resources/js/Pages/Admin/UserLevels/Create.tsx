import LevelForm from '@/Pages/Admin/UserLevels/Partials/LevelForm';

type Permission = {
    key: string;
    name: string;
    group: string;
    description: string;
    locked?: boolean;
};

export default function Create({
    categories,
    permissions,
    clientDenied = [],
}: {
    categories: Array<{ uuid: string; name: string }>;
    permissions: Permission[];
    clientDenied?: string[];
}) {
    return (
        <LevelForm
            title="Add new user level"
            description="Create a category, or a subcategory under a category. Leave permissions on the default, or override them."
            action={route('admin.user-levels.store')}
            method="post"
            categories={categories}
            permissions={permissions}
            clientDenied={clientDenied}
        />
    );
}
