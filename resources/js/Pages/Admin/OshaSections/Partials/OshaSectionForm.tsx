import CreatableSelect, { type CreatableOption } from '@/Components/CreatableSelect';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import RichTextEditor from '@/Components/RichTextEditor';
import TextInput from '@/Components/TextInput';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

export type OshaSectionFormValues = {
    title: string;
    osha_code: string | null;
    osha_category_id: number | string | null;
    installation_types: string[];
    content: string;
    key_takeaways: string | null;
    is_active: boolean;
};

type OshaSectionFormProps = {
    action: string;
    method?: 'post' | 'patch';
    categories: CreatableOption[];
    installationTypes: string[];
    section?: OshaSectionFormValues;
};

const fieldClass = 'mt-1 block h-11 w-full';

export default function OshaSectionForm({
    action,
    method = 'post',
    categories,
    installationTypes,
    section,
}: OshaSectionFormProps) {
    const form = useForm<OshaSectionFormValues>({
        title: section?.title ?? '',
        osha_code: section?.osha_code ?? '',
        osha_category_id: section?.osha_category_id ? String(section.osha_category_id) : '',
        installation_types: section?.installation_types ?? [],
        content: section?.content ?? '',
        key_takeaways: section?.key_takeaways ?? '',
        is_active: section?.is_active ?? true,
    });
    const selectedTypes = form.data.installation_types;
    const allSelected = installationTypes.length > 0 && installationTypes.every((type) => selectedTypes.includes(type));

    const toggleType = (type: string) => {
        form.setData(
            'installation_types',
            selectedTypes.includes(type)
                ? selectedTypes.filter((item) => item !== type)
                : [...selectedTypes, type],
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(method, action);
    };

    return (
        <form id="osha-section-form" noValidate onSubmit={submit} className="flex flex-col gap-6">
            <FormActionFab
                form="osha-section-form"
                cancelHref={route('admin.osha-sections.index')}
                saveLabel={method === 'post' ? 'Save topic' : 'Save changes'}
                disabled={form.processing}
            />
            {Object.keys(form.errors).length > 0 && (
                <div role="alert" className="rounded-lg border border-destructive/50 bg-destructive/5 p-4 text-sm text-destructive">
                    Please correct the highlighted fields before saving.
                </div>
            )}
            <Card className="shadow-sm">
                <CardHeader>
                    <CardTitle>Safety topic</CardTitle>
                    <CardDescription>
                        Write the talking points a foreman reads to the crew.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-5">
                    <div>
                        <InputLabel htmlFor="osha-title" value="Title" />
                        <TextInput
                            id="osha-title"
                            value={form.data.title}
                            className={fieldClass}
                            onChange={(event) => form.setData('title', event.target.value)}
                            autoFocus
                        />
                        <InputError message={form.errors.title} className="mt-2" />
                    </div>
                    <div className="grid gap-5 md:grid-cols-2">
                        <div>
                            <InputLabel htmlFor="osha-code" value="OSHA code" />
                            <TextInput
                                id="osha-code"
                                value={form.data.osha_code}
                                className={fieldClass}
                                placeholder="1926.1053"
                                onChange={(event) => form.setData('osha_code', event.target.value)}
                            />
                            <InputError message={form.errors.osha_code} className="mt-2" />
                        </div>
                        <CreatableSelect
                            id="osha-category"
                            label="Category"
                            compact
                            value={form.data.osha_category_id ? String(form.data.osha_category_id) : ''}
                            options={categories}
                            optionsProp="categories"
                            createRoute={route('admin.osha-sections.categories.store')}
                            entityLabel="category"
                            placeholder="Fall Protection"
                            error={form.errors.osha_category_id}
                            onChange={(categoryId) => form.setData('osha_category_id', categoryId)}
                        />
                    </div>
                    <fieldset>
                        <legend className="text-sm font-medium text-foreground">Installation type</legend>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Select every installation this topic covers. Select all three when it applies to the whole crew.
                        </p>
                        <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2">
                            <label className="flex items-center gap-2 text-sm text-foreground">
                                <input
                                    type="checkbox"
                                    checked={allSelected}
                                    onChange={() => form.setData('installation_types', allSelected ? [] : [...installationTypes])}
                                    className="size-4 rounded border-border text-emerald-600 focus:ring-ring"
                                />
                                All installations
                            </label>
                            {installationTypes.map((type) => (
                                <label key={type} className="flex items-center gap-2 text-sm text-foreground">
                                    <input
                                        type="checkbox"
                                        name="installation_types[]"
                                        value={type}
                                        checked={selectedTypes.includes(type)}
                                        onChange={() => toggleType(type)}
                                        className="size-4 rounded border-border text-emerald-600 focus:ring-ring"
                                    />
                                    {type}
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.installation_types} className="mt-2" />
                    </fieldset>
                    <div>
                        <InputLabel htmlFor="osha-content" value="Talking points" />
                        <div className="mt-1">
                            <RichTextEditor
                                id="osha-content"
                                value={form.data.content}
                                onChange={(html) => form.setData('content', html)}
                                placeholder="What the foreman says to the crew"
                                error={form.errors.content}
                                showPlaceholders={false}
                                allowSideToolbar={false}
                            />
                        </div>
                        <InputError message={form.errors.content} className="mt-2" />
                    </div>
                    <div>
                        <InputLabel htmlFor="osha-takeaways" value="Key takeaways" />
                        <textarea
                            id="osha-takeaways"
                            value={form.data.key_takeaways}
                            rows={5}
                            placeholder={'Inspect the ladder before climbing\nKeep three points of contact'}
                            className="mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring"
                            onChange={(event) => form.setData('key_takeaways', event.target.value)}
                        />
                        <InputError message={form.errors.key_takeaways} className="mt-2" />
                    </div>
                    <label className="flex items-center gap-2 text-sm text-foreground">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(event) => form.setData('is_active', event.target.checked)}
                            className="size-4 rounded border-border text-emerald-600 focus:ring-ring"
                        />
                        Visible to foremen
                    </label>
                </CardContent>
            </Card>
        </form>
    );
}
