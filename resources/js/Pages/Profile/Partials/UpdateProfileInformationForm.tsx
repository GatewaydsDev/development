import CreatableSelect, { type CreatableOption } from '@/Components/CreatableSelect';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import { UserIcon } from 'lucide-react';
import FormActionFab from '@/Components/FormActionFab';
import TextInput from '@/Components/TextInput';
import UserAvatar from '@/Components/UserAvatar';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ChangeEvent, FormEventHandler, useMemo, useState } from 'react';

export default function UpdateProfileInformation({
    mustVerifyEmail,
    status,
    titles = [],
    className = '',
}: {
    mustVerifyEmail: boolean;
    status?: string;
    titles?: CreatableOption[];
    className?: string;
}) {
    const user = usePage().props.auth.user;

    const { data, setData, post, transform, errors, processing } =
        useForm<{ name: string; email: string; profile_title: string; avatar: File | null }>({
            name: user.name,
            email: user.email,
            profile_title: user.profile_title ?? '',
            avatar: null,
        });
    const [avatarPreview, setAvatarPreview] = useState<string | null>(
        user.avatar_url ?? null,
    );
    const [addedTitles, setAddedTitles] = useState<CreatableOption[]>([]);
    const titleOptions = useMemo(() => {
        const options = new Map<string, CreatableOption>();

        [...titles, ...addedTitles].forEach((title) => {
            const name = title.name.trim();

            if (name !== '') {
                options.set(name.toLowerCase(), { ...title, name });
            }
        });

        const current = data.profile_title.trim();

        if (current !== '' && !options.has(current.toLowerCase())) {
            options.set(current.toLowerCase(), { id: -1, name: current });
        }

        return [...options.values()].sort((left, right) => left.name.localeCompare(right.name));
    }, [addedTitles, data.profile_title, titles]);
    const selectedTitle = titleOptions.find(
        (title) => title.name.toLowerCase() === data.profile_title.trim().toLowerCase(),
    );

    transform((formData) => ({ ...formData, _method: 'PATCH' }));

    const onAvatarChange = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;

        setData('avatar', file);
        setAvatarPreview(file ? URL.createObjectURL(file) : user.avatar_url ?? null);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('profile.update'), { forceFormData: true });
    };

    return (
        <section className={className}>
            <header>
                <h2 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                    <UserIcon className="size-5 text-emerald-600 dark:text-emerald-300" />
                    Profile Information
                </h2>

                <p className="mt-1 text-sm text-muted-foreground">
                    Update your account's profile information and email address.
                </p>
            </header>

            <form onSubmit={submit} className="mt-6 space-y-6">
                <div className="flex items-center gap-4">
                    <UserAvatar
                        name={data.name}
                        avatarUrl={avatarPreview}
                        className="size-16 text-xl"
                    />
                    <div>
                        <InputLabel htmlFor="avatar" value="Avatar image" />
                        <input
                            id="avatar"
                            type="file"
                            accept="image/png,image/jpeg,image/jpg,image/webp"
                            onChange={onAvatarChange}
                            className="mt-1 block w-full text-sm text-muted-foreground file:mr-4 file:rounded-md file:border-0 file:bg-emerald-600 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-emerald-700"
                        />
                        <p className="mt-1 text-xs text-muted-foreground">
                            PNG, JPG, or WEBP up to 4MB.
                        </p>
                        <InputError className="mt-2" message={errors.avatar} />
                    </div>
                </div>

                <div>
                    <InputLabel htmlFor="name" value="Name" />

                    <TextInput
                        id="name"
                        className="mt-1 block w-full"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        required
                        isFocused
                        autoComplete="name"
                    />

                    <InputError className="mt-2" message={errors.name} />
                </div>

                <CreatableSelect
                    id="profile_title"
                    label="Title"
                    value={selectedTitle ? String(selectedTitle.id) : ''}
                    options={titleOptions}
                    allowCreate
                    showCreateFooter
                    entityLabel="title"
                    placeholder="Choose a title"
                    error={errors.profile_title}
                    onCreateName={(name) => {
                        const title = name.trim().slice(0, 80);
                        const existing = titleOptions.find(
                            (option) => option.name.toLowerCase() === title.toLowerCase(),
                        );

                        if (existing) {
                            setData('profile_title', existing.name);

                            return;
                        }

                        setAddedTitles((current) => [...current, { id: -Date.now(), name: title }]);
                        setData('profile_title', title);
                    }}
                    onChange={(_id, option) => setData('profile_title', option?.name ?? '')}
                />

                <div>
                    <InputLabel htmlFor="email" value="Email" />

                    <TextInput
                        id="email"
                        type="email"
                        className="mt-1 block w-full"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        required
                        autoComplete="username"
                    />

                    <InputError className="mt-2" message={errors.email} />
                </div>

                {mustVerifyEmail && user.email_verified_at === null && (
                    <div>
                        <p className="mt-2 text-sm text-foreground">
                            Your email address is unverified.
                            <Link
                                href={route('verification.send')}
                                method="post"
                                as="button"
                                className="rounded-md text-sm text-muted-foreground underline hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                            >
                                Click here to re-send the verification email.
                            </Link>
                        </p>

                        {status === 'verification-link-sent' && (
                            <div className="mt-2 text-sm font-medium text-green-600">
                                A new verification link has been sent to your
                                email address.
                            </div>
                        )}
                    </div>
                )}

                <FormActionFab
                    cancelHref={route('dashboard')}
                    saveLabel="Save profile"
                    disabled={processing}
                />
            </form>
        </section>
    );
}
