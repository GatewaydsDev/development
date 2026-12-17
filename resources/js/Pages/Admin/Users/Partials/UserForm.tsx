import CreatableSelect, {
    type CreatableOption,
} from '@/Components/CreatableSelect';
import EmailAddressInput from '@/Components/EmailAddressInput';
import FormActionFab from '@/Components/FormActionFab';
import FormSection from '@/Components/ContactDirectory/FormSection';
import UserContactFields, {
    type UserContactRow,
} from '@/Pages/Admin/Users/Partials/UserContactFields';
import InputError from '@/Components/InputError';
import SearchableSelect from '@/Components/SearchableSelect';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import UserAvatar from '@/Components/UserAvatar';
import UserLevelSelect, {
    type AccessPermission,
} from '@/Components/UserLevelSelect';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {Link, useForm} from '@inertiajs/react';
import {
    Check,
    ContactIcon,
    Copy,
    Eye,
    EyeOff,
    KeyRoundIcon,
    PlugIcon,
    SparklesIcon,
    UserRoundIcon,
} from 'lucide-react';
import {ChangeEvent, FormEventHandler, useEffect, useMemo, useRef, useState} from 'react';

const clientLevelNames = ['Client', 'Client View', 'Client Manager', 'Client Administrator'];
const clientLeadLevelNames = ['Client Manager', 'Client Administrator'];

const levelIsClient = (level?: { name: string; parent_name?: string | null }) =>
    Boolean(
        level &&
            (clientLevelNames.includes(level.name) ||
                (level.parent_name != null && clientLevelNames.includes(level.parent_name))),
    );

type Level = {
    id: number;
    uuid: string;
    name: string;
    parent_name?: string | null;
};

type Language = {
    id: number;
    name: string;
    abbreviation: string;
};

type ContactValue = {
    email?: string;
    phone?: string;
    country?: string;
    is_primary: boolean;
};

type UserFormData = {
    name: string;
    company_id: string;
    company_name: string;
    email: string;
    avatar: File | null;
    date_of_birth: string;
    timezone: string;
    language_id: string;
    level_id: string;
    client_company_uuid: string;
    client_company_name: string;
    client_company_master: boolean;
    employee_uuid: string;
    status: string;
    status_reason: string;
    password: string;
    password_confirmation: string;
    job_title: string;
    microsoft_mailbox: string;
    microsoft_tenant_id: string;
    microsoft_client_id: string;
    microsoft_client_secret_id: string;
    microsoft_client_secret: string;
    remove_microsoft_client_secret: boolean;
    emails: ContactValue[];
    phones: ContactValue[];
};

type UserFormProps = {
    userId?: number;
    levels: Level[];
    languages: Language[];
    accessPermissions?: AccessPermission[];
    canCreateUserLevel?: boolean;
    canAssignMailbox?: boolean;
    superAdminLevelNames?: string[];
    canChangeStatus?: boolean;
    positions?: CreatableOption[];
    microsoftSecretSaved?: boolean;
    submitLabel: string;
    title: string;
    description: string;
    action: string;
    method?: 'post' | 'patch';
    initialValues?: Partial<Omit<UserFormData, 'avatar'>>;
    currentAvatarUrl?: string | null;
    passwordOptional?: boolean;
    userDefaults?: UserDefaultsData | null;
    clientCompanies?: { uuid: string; name: string }[];
    companies?: { id: number; name: string }[];
    employees?: {
        uuid: string;
        name: string;
        email?: string | null;
        job_title?: string | null;
        department?: string | null;
        status?: string | null;
        status_label: string;
    }[];
    timezones?: {
        id: string;
        country: string;
        country_code?: string | null;
        city: string;
        label: string;
        offset?: string | null;
        coverage?: string | null;
        aliases?: string[];
    }[];
};

export type UserDefaultsData = {
    password: string | null;
    level_id: number | null;
    language_id: number | null;
    can_manage: boolean;
};

const generatePassword = () => {
    const chars =
        'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%&*?';
    const bytes = crypto.getRandomValues(new Uint32Array(14));
    const body = Array.from(bytes, (byte) => chars[byte % chars.length]);

    return `${body.join('')}Aa1!`;
};

const passwordRules = (password: string, confirmation: string) => [
    { label: '12 characters', ok: password.length >= 12 },
    { label: 'Uppercase letter', ok: /[A-Z]/.test(password) },
    { label: 'Lowercase letter', ok: /[a-z]/.test(password) },
    { label: 'A number', ok: /\d/.test(password) },
    { label: 'A symbol', ok: /[^A-Za-z0-9]/.test(password) },
    {
        label: 'Passwords match',
        ok: password.length > 0 && password === confirmation,
    },
];

function PasswordRulesCard({
    password,
    confirmation,
}: {
    password: string;
    confirmation: string;
}) {
    const rules = passwordRules(password, confirmation);
    const done = rules.filter((rule) => rule.ok).length;
    const ready = done === rules.length;

    return (
        <div
            role="status"
            aria-live="polite"
            className={`rounded-xl border px-3 py-2.5 shadow-sm ${
                ready
                    ? 'border-emerald-600/40 bg-emerald-600/10'
                    : 'border-border bg-card'
            }`}
        >
            <div className="flex items-center justify-between gap-3">
                <p className="text-xs font-semibold text-foreground">
                    Password rules
                </p>
                <p className="text-[11px] font-medium tabular-nums text-muted-foreground">
                    {done} of {rules.length}
                </p>
            </div>
            <ul className="mt-2 grid grid-cols-2 gap-x-3 gap-y-1.5 sm:grid-cols-3">
                {rules.map((rule) => (
                    <li
                        key={rule.label}
                        className={`flex items-center gap-1.5 text-xs ${
                            rule.ok
                                ? 'text-emerald-700 dark:text-emerald-300'
                                : 'text-muted-foreground'
                        }`}
                    >
                        <span
                            className={`flex size-4 shrink-0 items-center justify-center rounded-full border ${
                                rule.ok
                                    ? 'border-emerald-600 bg-emerald-600/15 text-emerald-600 dark:text-emerald-400'
                                    : 'border-border bg-background text-transparent'
                            }`}
                        >
                            <Check
                                className="size-3"
                                strokeWidth={3}
                            />
                        </span>
                        {rule.label}
                    </li>
                ))}
            </ul>
        </div>
    );
}

const formatDateOfBirth = (value: string) => {
    const digits = value.replace(/\D/g, '').slice(0, 8);

    if (digits.length <= 2) {
        return digits;
    }

    if (digits.length <= 4) {
        return `${digits.slice(0, 2)}/${digits.slice(2)}`;
    }

    return `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
};

const parseDateOfBirth = (value: string) => {
    const match = value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);

    if (!match) {
        return null;
    }

    const month = Number(match[1]);
    const day = Number(match[2]);
    const year = Number(match[3]);
    const date = new Date(year, month - 1, day);

    if (
        date.getFullYear() !== year ||
        date.getMonth() !== month - 1 ||
        date.getDate() !== day
    ) {
        return null;
    }

    return date;
};

const getAgeInYears = (dateOfBirth: Date) => {
    const today = new Date();
    let age = today.getFullYear() - dateOfBirth.getFullYear();
    const birthdayThisYear = new Date(
        today.getFullYear(),
        dateOfBirth.getMonth(),
        dateOfBirth.getDate(),
    );

    if (today < birthdayThisYear) {
        age -= 1;
    }

    return age;
};

function CopyableIdInput({
                             id,
                             label,
                             value,
                             placeholder,
                             error,
                             onChange,
                         }: {
    id: string;
    label: string;
    value: string;
    placeholder: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    const [copied, setCopied] = useState(false);
    const canCopy = value.trim() !== '';

    const copyValue = async () => {
        if (!canCopy) {
            return;
        }

        await navigator.clipboard.writeText(value.trim());
        setCopied(true);
        window.setTimeout(() => setCopied(false), 1500);
    };

    return (
        <div className="flex flex-col gap-2">
            <InputLabel
                htmlFor={id}
                value={label}
                className="text-emerald-700 dark:text-emerald-300"
            />
            <div className="relative">
                <TextInput
                    id={id}
                    value={value}
                    className="h-9 w-full border-border bg-background pe-11 text-sm text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                    placeholder={placeholder}
                    onChange={(event) => onChange(event.target.value)}
                />
                <button
                    type="button"
                    onClick={() => void copyValue()}
                    disabled={!canCopy}
                    className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background disabled:cursor-not-allowed disabled:opacity-40"
                    aria-label={copied ? `${label} copied` : `Copy ${label}`}
                >
                    {copied ? (
                        <Check className="size-4"/>
                    ) : (
                        <Copy className="size-4"/>
                    )}
                </button>
            </div>
            <InputError message={error}/>
        </div>
    );
}

const NEW_COMPANY = '__new__';

export default function UserForm({
                                     userId,
                                     levels,
                                     languages,
                                     accessPermissions = [],
                                     canCreateUserLevel = false,
                                     canAssignMailbox = false,
                                     superAdminLevelNames = ['Super Admin', 'Super Administrator'],
                                     canChangeStatus = false,
                                     positions = [],
                                     microsoftSecretSaved = false,
                                     submitLabel,
                                     title,
                                     description,
                                     action,
                                     method = 'post',
                                     initialValues = {},
                                     currentAvatarUrl = null,
                                     passwordOptional = false,
                                     userDefaults = null,
                                     clientCompanies = [],
                                     companies = [],
                                     employees = [],
                                     timezones = [],
                                 }: UserFormProps) {
    const applyDefaults = !passwordOptional && userDefaults !== null;
    const [addedPositions, setAddedPositions] = useState<CreatableOption[]>([]);
    const [showPassword, setShowPassword] = useState(false);
    const [showMicrosoftSecret, setShowMicrosoftSecret] = useState(false);
    const [showPasswordConfirmation, setShowPasswordConfirmation] =
        useState(false);
    const [checkingEmail, setCheckingEmail] = useState(false);
    const [emailTaken, setEmailTaken] = useState(false);
    const [avatarPreview, setAvatarPreview] = useState<string | null>(
        currentAvatarUrl,
    );
    const {data, setData, errors, processing, post, transform} =
        useForm<UserFormData>({
            name: initialValues.name ?? '',
            company_id: initialValues.company_id ?? '',
            company_name: initialValues.company_name ?? '',
            email: initialValues.email ?? '',
            avatar: null,
            date_of_birth: initialValues.date_of_birth ?? '',
            timezone: initialValues.timezone ?? '',
            language_id:
                initialValues.language_id ??
                (applyDefaults && userDefaults?.language_id
                    ? String(userDefaults.language_id)
                    : ''),
            level_id:
                initialValues.level_id ??
                (applyDefaults && userDefaults?.level_id
                    ? String(userDefaults.level_id)
                    : ''),
            client_company_uuid: initialValues.client_company_uuid ?? '',
            client_company_name: '',
            client_company_master: initialValues.client_company_master ?? false,
            employee_uuid: initialValues.employee_uuid ?? '',
            status: initialValues.status ?? 'active',
            status_reason: '',
            password: applyDefaults ? (userDefaults?.password ?? '') : '',
            password_confirmation: applyDefaults
                ? (userDefaults?.password ?? '')
                : '',
            job_title: initialValues.job_title ?? '',
            microsoft_mailbox: initialValues.microsoft_mailbox ?? '',
            microsoft_tenant_id: initialValues.microsoft_tenant_id ?? '',
            microsoft_client_id: initialValues.microsoft_client_id ?? '',
            microsoft_client_secret_id:
                initialValues.microsoft_client_secret_id ?? '',
            microsoft_client_secret: '',
            remove_microsoft_client_secret: false,
            emails: initialValues.emails ?? [],
            phones: initialValues.phones ?? [],
        });

    const [passwordCopied, setPasswordCopied] = useState(false);
    const [passwordFieldActive, setPasswordFieldActive] = useState(false);
    const passwordFocusTimer = useRef<number | null>(null);
    const showPasswordRules =
        passwordFieldActive ||
        data.password !== '' ||
        data.password_confirmation !== '';
    const focusPasswordRules = () => {
        if (passwordFocusTimer.current !== null) {
            window.clearTimeout(passwordFocusTimer.current);
        }

        setPasswordFieldActive(true);
    };
    const blurPasswordRules = () => {
        passwordFocusTimer.current = window.setTimeout(() => {
            setPasswordFieldActive(false);
        }, 120);
    };

    const setBothPasswords = (value: string) => {
        setData((current) => ({
            ...current,
            password: value,
            password_confirmation: value,
        }));
        setShowPassword(true);
        setShowPasswordConfirmation(true);
    };

    const copyPassword = async () => {
        await navigator.clipboard.writeText(data.password);
        setPasswordCopied(true);
        window.setTimeout(() => setPasswordCopied(false), 1500);
    };

    const selectedLevel = levels.find((level) => String(level.id) === data.level_id);
    const selectedLevelName = selectedLevel?.name ?? '';
    const editingSuperAdmin = superAdminLevelNames.includes(selectedLevelName);
    const isClientLevel = levelIsClient(selectedLevel);
    const isEmployeeLevel = selectedLevelName === 'Employee';
    const selectedEmployee = employees.find((employee) => employee.uuid === data.employee_uuid) ?? null;
    const creatingCompany = data.client_company_uuid === NEW_COMPANY;
    const positionOptions = useMemo(() => {
        const options = new Map<string, CreatableOption>();

        [...positions, ...addedPositions].forEach((position) => {
            const name = position.name.trim();

            if (name !== '') {
                options.set(name.toLowerCase(), {...position, name});
            }
        });

        const current = data.job_title.trim();

        if (current !== '' && !options.has(current.toLowerCase())) {
            options.set(current.toLowerCase(), {id: -1, name: current});
        }

        return [...options.values()].sort((left, right) =>
            left.name.localeCompare(right.name),
        );
    }, [addedPositions, data.job_title, positions]);
    const countryOptions = useMemo(() => {
        const names = new Set(timezones.map((zone) => zone.country).filter(Boolean));

        return [...names]
            .sort((left, right) => left.localeCompare(right))
            .map((country) => ({value: country, label: country}));
    }, [timezones]);
    const defaultTimezoneCountry =
        timezones.find((zone) => zone.country_code === 'US')?.country ?? 'United States';
    const [timezoneCountry, setTimezoneCountry] = useState(() => {
        const saved = (initialValues.timezone ?? '').trim();
        const match = timezones.find(
            (zone) => zone.id === saved || (zone.aliases ?? []).includes(saved),
        );

        return match?.country ?? defaultTimezoneCountry;
    });
    const [timezoneQuery, setTimezoneQuery] = useState('');
    const timezoneRows = timezones.filter((zone) => zone.country === timezoneCountry);
    const timezoneSearch = timezoneQuery.trim().toLowerCase();
    const visibleTimezones = timezoneRows.filter((zone) => {
        if (timezoneSearch === '') {
            return true;
        }

        return [zone.city, zone.offset, zone.coverage, zone.label, zone.id]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(timezoneSearch));
    });
    const companyOptions = useMemo(() => {
        const options = companies.map((company) => ({
            id: company.id,
            name: company.name,
        }));
        const current = data.company_name.trim();
        const linked = data.company_id !== ''
            && options.some((option) => String(option.id) === data.company_id);

        if (
            !linked
            && current !== ''
            && !options.some((option) => option.name.toLowerCase() === current.toLowerCase())
        ) {
            options.push({id: current, name: current});
        }

        return options;
    }, [companies, data.company_id, data.company_name]);
    const companyDraft = useRef({
        id: initialValues.company_id ?? '',
        name: initialValues.company_name ?? '',
    });
    const assignCompany = (id: string, option?: CreatableOption) => {
        const match = companies.find((company) => String(company.id) === id);
        const next = {
            id: match ? String(match.id) : '',
            name: match ? match.name : (option?.name ?? id).trim(),
        };

        companyDraft.current = next;
        setData((current) => ({
            ...current,
            company_id: next.id,
            company_name: next.name,
        }));
    };
    const selectedPosition = positionOptions.find(
        (position) =>
            position.name.toLowerCase() === data.job_title.trim().toLowerCase(),
    );
    const [hasMicrosoft, setHasMicrosoft] = useState(
        Boolean(initialValues.microsoft_mailbox),
    );
    const showMicrosoftCredentials =
        canAssignMailbox && editingSuperAdmin && hasMicrosoft;

    transform((formData) => {
        const payload = method === 'patch'
            ? {...formData, _method: 'PATCH'}
            : formData;
        const selected = levels.find((level) => String(level.id) === formData.level_id);
        const levelName = selected?.name ?? '';
        const rest: Partial<typeof payload> = {...payload};

        if (!levelIsClient(selected)) {
            rest.client_company_uuid = '';
            rest.client_company_name = '';
            rest.client_company_master = false;
        } else if (rest.client_company_uuid === NEW_COMPANY) {
            rest.client_company_uuid = '';
        } else {
            rest.client_company_name = '';
        }

        if (levelName !== 'Employee') {
            rest.employee_uuid = '';
        }

        rest.company_id = companyDraft.current.id;
        rest.company_name = companyDraft.current.name;

        if (!canAssignMailbox) {
            delete rest.microsoft_mailbox;
        } else if (!hasMicrosoft) {
            rest.microsoft_mailbox = '';
        }

        if (
            !canAssignMailbox ||
            !superAdminLevelNames.includes(levelName)
        ) {
            delete rest.microsoft_tenant_id;
            delete rest.microsoft_client_id;
            delete rest.microsoft_client_secret_id;
            delete rest.microsoft_client_secret;
            delete rest.remove_microsoft_client_secret;
        }

        return rest;
    });

    const onAvatarChange = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;

        setData('avatar', file);
        setAvatarPreview(file ? URL.createObjectURL(file) : currentAvatarUrl);
    };
    const dateOfBirthFeedback = useMemo(() => {
        if (!data.date_of_birth) {
            return null;
        }

        if (data.date_of_birth.length < 10) {
            return {
                type: 'error' as const,
                message: 'Enter a complete date in MM/DD/YYYY format.',
            };
        }

        const dateOfBirth = parseDateOfBirth(data.date_of_birth);
        const today = new Date();

        if (!dateOfBirth || dateOfBirth > today) {
            return {
                type: 'error' as const,
                message: 'Enter a valid date of birth.',
            };
        }

        const age = getAgeInYears(dateOfBirth);

        return {
            type: 'success' as const,
            message:
                age === 1
                    ? '1 year old'
                    : `${Math.max(age, 0).toLocaleString()} years old`,
        };
    }, [data.date_of_birth]);
    const hasDateOfBirthError = dateOfBirthFeedback?.type === 'error';
    const formRef = useRef<HTMLFormElement>(null);

    useEffect(() => {
        const form = formRef.current;

        if (!form) {
            return;
        }

        const frame = window.requestAnimationFrame(() => {
            const active = document.activeElement;

            if (
                active instanceof HTMLElement &&
                active !== document.body &&
                form.contains(active)
            ) {
                return;
            }

            const fields = form.querySelectorAll<HTMLElement>(
                'input, select, textarea, button[data-empty="true"]',
            );

            for (const field of fields) {
                if (
                    field instanceof HTMLInputElement &&
                    [
                        'hidden',
                        'file',
                        'checkbox',
                        'radio',
                        'button',
                        'submit',
                        'reset',
                    ].includes(field.type)
                ) {
                    continue;
                }

                if (
                    (field instanceof HTMLInputElement ||
                        field instanceof HTMLSelectElement ||
                        field instanceof HTMLTextAreaElement ||
                        field instanceof HTMLButtonElement) &&
                    field.disabled
                ) {
                    continue;
                }

                if (
                    passwordOptional &&
                    (field.id === 'password' ||
                        field.id === 'password_confirmation')
                ) {
                    continue;
                }

                if (field.id === 'microsoft-client-secret') {
                    continue;
                }

                const filled =
                    field instanceof HTMLInputElement ||
                    field instanceof HTMLTextAreaElement ||
                    field instanceof HTMLSelectElement
                        ? field.value.trim() !== ''
                        : field.dataset.empty !== 'true';

                if (filled) {
                    continue;
                }

                field.focus();
                field.scrollIntoView({block: 'center'});
                break;
            }
        });

        return () => window.cancelAnimationFrame(frame);
    }, [passwordOptional]);

    useEffect(() => {
        const email = data.email.trim();

        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            setCheckingEmail(false);
            setEmailTaken(false);
            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(async () => {
            setCheckingEmail(true);

            const params = new URLSearchParams({email});

            if (userId) {
                params.set('user_id', String(userId));
            }

            try {
                const response = await fetch(
                    `${route('admin.users.email-availability')}?${params.toString()}`,
                    {
                        signal: controller.signal,
                    },
                );

                if (!response.ok) {
                    return;
                }

                const result = (await response.json()) as {
                    available: boolean;
                };

                setEmailTaken(!result.available);
            } catch (error) {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    setEmailTaken(false);
                }
            } finally {
                if (!controller.signal.aborted) {
                    setCheckingEmail(false);
                }
            }
        }, 450);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [data.email, userId]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (hasDateOfBirthError) {
            return;
        }

        post(action, {forceFormData: true});
    };
    return (
        <Card className="shadow-sm">
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                <CardDescription>{description}</CardDescription>
            </CardHeader>
            <CardContent>
                <form ref={formRef} autoComplete="off" onSubmit={submit}
                      className="flex w-full min-w-0 max-w-full flex-col gap-6 pr-4 pb-28 sm:pr-20 lg:pb-6">
                    <FormActionFab
                        cancelHref={route('admin.users.index')}
                        saveLabel={submitLabel}
                        disabled={
                            processing ||
                            checkingEmail ||
                            emailTaken ||
                            hasDateOfBirthError
                        }
                    />
                    <FormSection icon={UserRoundIcon} tone="emerald" title="Profile"
                                 description="Name, photo, and preferences.">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <UserAvatar
                                name={data.name}
                                avatarUrl={avatarPreview}
                                className="size-16 text-xl"
                            />
                            <div className="flex flex-col gap-2">
                                <InputLabel
                                    htmlFor="avatar"
                                    value="Avatar image"
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <input
                                    id="avatar"
                                    type="file"
                                    accept="image/png,image/jpeg,image/jpg,image/webp"
                                    onChange={onAvatarChange}
                                    className="block w-full text-sm text-muted-foreground file:mr-4 file:rounded-md file:border-0 file:bg-emerald-600 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-emerald-700"
                                />
                                <p className="text-xs text-muted-foreground">
                                    PNG, JPG, or WEBP up to 4MB. Leave empty to keep
                                    the current image.
                                </p>
                                <InputError message={errors.avatar}/>
                            </div>
                        </div>

                        <div className="grid gap-5 md:grid-cols-2 max-md:overflow-x-auto max-md:overscroll-x-contain">
                            <div className="flex flex-col gap-2 md:col-span-2 md:max-w-md">
                                <InputLabel
                                    htmlFor="language_id"
                                    value="Preferred language"
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <select
                                    id="language_id"
                                    value={data.language_id}
                                    onChange={(event) =>
                                        setData('language_id', event.target.value)
                                    }
                                    className="h-11 rounded-md border border-border bg-background px-3 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring"
                                >
                                    <option value="">
                                        Select a preferred language
                                    </option>
                                    {languages.map((language) => (
                                        <option
                                            key={language.id}
                                            value={language.id}
                                        >
                                            {language.name} ({language.abbreviation.toUpperCase()})
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.language_id}/>
                            </div>

                            <div className="flex flex-col gap-2">
                                <InputLabel
                                    htmlFor="name"
                                    value="Full name"
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <TextInput
                                    id="name"
                                    value={data.name}
                                    className="h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                    autoComplete="name"
                                    onChange={(event) =>
                                        setData('name', event.target.value)
                                    }
                                />
                                <InputError message={errors.name}/>
                            </div>

                            <div className="flex flex-col gap-2">
                                <CreatableSelect
                                    id="company_name"
                                    label="Company name"
                                    value={data.company_id !== '' ? data.company_id : data.company_name}
                                    options={companyOptions}
                                    allowCreate={false}
                                    keepTypedValue
                                    entityLabel="company"
                                    placeholder="Choose a company or type a name"
                                    hint="Choose a company from the list, or type a name. A typed name is saved on this user."
                                    error={errors.company_name || errors.company_id}
                                    onChange={assignCompany}
                                />
                            </div>

                            <div className="flex flex-col gap-2">
                                <CreatableSelect
                                    id="job_title"
                                    label="Job title"
                                    value={
                                        selectedPosition
                                            ? String(selectedPosition.id)
                                            : ''
                                    }
                                    options={positionOptions}
                                    allowCreate
                                    showCreateFooter
                                    entityLabel="job title"
                                    placeholder="Choose a job title"
                                    error={errors.job_title}
                                    onCreateName={(name) => {
                                        const position = name
                                            .trim()
                                            .slice(0, 80);
                                        const existing = positionOptions.find(
                                            (option) =>
                                                option.name.toLowerCase() ===
                                                position.toLowerCase(),
                                        );

                                        if (existing) {
                                            setData(
                                                'job_title',
                                                existing.name,
                                            );

                                            return;
                                        }

                                        setAddedPositions((current) => [
                                            ...current,
                                            {id: -Date.now(), name: position},
                                        ]);
                                        setData('job_title', position);
                                    }}
                                    onChange={(_id, option) =>
                                        setData(
                                            'job_title',
                                            option?.name ?? '',
                                        )
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    Choose an existing title or add one. The email signature uses this title with the full name and primary phone.
                                </p>
                            </div>

                            <div className="flex flex-col gap-2">
                                <InputLabel
                                    htmlFor="date_of_birth"
                                    value="Date of birth"
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <TextInput
                                    id="date_of_birth"
                                    value={data.date_of_birth}
                                    className="h-11 w-40 border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                    inputMode="numeric"
                                    maxLength={10}
                                    placeholder="MM/DD/YYYY"
                                    aria-invalid={
                                        hasDateOfBirthError ? true : undefined
                                    }
                                    onChange={(event) =>
                                        setData(
                                            'date_of_birth',
                                            formatDateOfBirth(event.target.value),
                                        )
                                    }
                                />
                                <InputError message={errors.date_of_birth}/>
                                {dateOfBirthFeedback && (
                                    <p
                                        className={
                                            dateOfBirthFeedback.type === 'error'
                                                ? 'text-sm text-destructive'
                                                : 'text-sm text-muted-foreground'
                                        }
                                    >
                                        {dateOfBirthFeedback.message}
                                    </p>
                                )}
                            </div>

                            <div className="flex flex-col gap-2 md:col-span-2 md:max-w-md">
                                <InputLabel
                                    htmlFor="timezone_country"
                                    value="Country"
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <SearchableSelect
                                    id="timezone_country"
                                    value={timezoneCountry}
                                    options={countryOptions}
                                    placeholder="Select a country"
                                    onChange={(country) => {
                                        setTimezoneCountry(country);
                                        setTimezoneQuery('');

                                        const stillValid = timezones.some(
                                            (zone) =>
                                                zone.country === country &&
                                                (zone.id === data.timezone ||
                                                    (zone.aliases ?? []).includes(data.timezone)),
                                        );

                                        if (!stillValid) {
                                            setData('timezone', '');
                                        }
                                    }}
                                />
                            </div>

                            <div className="flex flex-col gap-2 md:col-span-2">
                                <div className="flex items-center justify-between gap-3">
                                    <InputLabel
                                        id="timezone"
                                        value="Timezone"
                                        className="text-emerald-700 dark:text-emerald-300"
                                    />
                                    {data.timezone !== '' ? (
                                        <button
                                            type="button"
                                            className="text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                                            onClick={() => setData('timezone', '')}
                                        >
                                            Clear
                                        </button>
                                    ) : null}
                                </div>
                                {timezoneRows.length > 8 ? (
                                    <TextInput
                                        id="timezone_search"
                                        value={timezoneQuery}
                                        className="h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                        placeholder="Search timezones"
                                        onChange={(event) => setTimezoneQuery(event.target.value)}
                                    />
                                ) : null}
                                <div
                                    role="group"
                                    aria-labelledby="timezone"
                                    className="flex max-h-80 flex-col gap-1 overflow-y-auto rounded-md border border-border bg-background p-1.5"
                                >
                                    {visibleTimezones.length === 0 ? (
                                        <p className="px-2 py-3 text-sm text-muted-foreground">
                                            No timezones match that search.
                                        </p>
                                    ) : visibleTimezones.map((zone) => {
                                        const selected =
                                            zone.id === data.timezone ||
                                            (zone.aliases ?? []).includes(data.timezone);

                                        return (
                                            <label
                                                key={zone.id}
                                                className={`flex cursor-pointer items-start gap-3 rounded-md px-2.5 py-2 ${
                                                    selected
                                                        ? 'bg-emerald-500/15 ring-1 ring-emerald-600/40'
                                                        : 'hover:bg-muted/50'
                                                }`}
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="mt-1 size-4 shrink-0 accent-emerald-600"
                                                    checked={selected}
                                                    onChange={() => setData('timezone', selected ? '' : zone.id)}
                                                />
                                                <span className="min-w-0 flex-1">
                                                    <span className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                                                        <span className="font-medium text-foreground">{zone.city}</span>
                                                        {zone.offset ? (
                                                            <span className="text-xs text-muted-foreground">{zone.offset}</span>
                                                        ) : null}
                                                    </span>
                                                    {zone.coverage ? (
                                                        <span className="mt-0.5 block text-xs text-muted-foreground">{zone.coverage}</span>
                                                    ) : null}
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                                {timezoneRows.some((zone) => (zone.offset ?? '').includes('*')) ? (
                                    <p className="text-xs text-muted-foreground">
                                        Hawaii stays on UTC−10. The asterisk marks the Aleutian Islands, which move to UTC−9 during daylight time.
                                    </p>
                                ) : null}
                                <InputError message={errors.timezone}/>
                            </div>
                        </div>
                    </FormSection>

                    <FormSection icon={KeyRoundIcon} tone="emerald" title="Access and password"
                                 description="Employee access to the system."
                                 action={
                                     userId && !editingSuperAdmin && canChangeStatus ? (
                                         <div className="flex w-full flex-col gap-2 sm:w-64">
                                             <label htmlFor="status" className="text-sm font-medium">
                                                 Account status
                                             </label>
                                             <select
                                                 id="status"
                                                 value={data.status}
                                                 onChange={(e) => setData('status', e.target.value)}
                                                 className="h-10 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground focus:border-ring focus:ring-ring"
                                             >
                                                 <option value="active">Active</option>
                                                 <option value="deactivated">Deactivated</option>
                                                 <option value="blocked">Blocked</option>
                                             </select>
                                             <p className="text-xs text-muted-foreground">
                                                 Only active users can sign in.
                                             </p>
                                             {data.status !== (initialValues.status ?? 'active') && (
                                                 <>
                                                     <label htmlFor="status_reason" className="text-sm font-medium">
                                                         Reason for the change
                                                     </label>
                                                     <textarea
                                                         id="status_reason"
                                                         rows={3}
                                                         maxLength={500}
                                                         value={data.status_reason}
                                                         onChange={(e) => setData('status_reason', e.target.value)}
                                                         className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                                     />
                                                     <InputError message={errors.status_reason}/>
                                                 </>
                                             )}
                                         </div>
                                     ) : null
                                 }>
                        <UserLevelSelect
                            id="level_id"
                            value={data.level_id}
                            levels={levels}
                            permissions={accessPermissions}
                            canCreate={canCreateUserLevel}
                            emptyLabel="Select a user level"
                            error={errors.level_id}
                            onChange={(levelId) => setData('level_id', levelId)}
                        />

                        {isEmployeeLevel && (
                            <div className="flex w-full flex-col gap-3 rounded-lg border border-border bg-muted/20 p-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <label htmlFor="employee_uuid" className="text-sm font-medium">
                                            Employee record
                                        </label>
                                        <p className="text-xs text-muted-foreground">
                                            This account connects to one employee. Someone already connected to another user is not listed.
                                        </p>
                                    </div>
                                    <Link
                                        href={route('admin.employees.index')}
                                        className="shrink-0 text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                                    >
                                        View employees
                                    </Link>
                                </div>
                                <SearchableSelect
                                    id="employee_uuid"
                                    value={data.employee_uuid}
                                    options={employees.map((employee) => ({
                                        value: employee.uuid,
                                        label: [employee.name, employee.job_title, employee.status_label]
                                            .filter(Boolean)
                                            .join(' · '),
                                    }))}
                                    placeholder={
                                        employees.length === 0
                                            ? 'No employees are available'
                                            : 'Search for an employee'
                                    }
                                    disabled={employees.length === 0}
                                    onChange={(uuid) => setData('employee_uuid', uuid)}
                                />
                                <InputError message={errors.employee_uuid}/>
                                {selectedEmployee ? (
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border border-border bg-background px-3 py-2 text-sm">
                                        <span className="font-medium text-foreground">{selectedEmployee.name}</span>
                                        {selectedEmployee.job_title ? (
                                            <span className="text-muted-foreground">{selectedEmployee.job_title}</span>
                                        ) : null}
                                        {selectedEmployee.email ? (
                                            <span className="text-muted-foreground">{selectedEmployee.email}</span>
                                        ) : null}
                                        <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${
                                            selectedEmployee.status === 'terminated'
                                                ? 'bg-destructive/10 text-destructive'
                                                : selectedEmployee.status === 'inactive'
                                                  ? 'bg-muted text-muted-foreground'
                                                  : selectedEmployee.status === 'on_leave'
                                                    ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300'
                                                    : 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        }`}>
                                            {selectedEmployee.status_label}
                                        </span>
                                    </div>
                                ) : null}
                            </div>
                        )}

                        {isClientLevel && (
                            <div className="flex w-full flex-col gap-3 rounded-lg border border-border bg-muted/20 p-4">
                                <div>
                                    <label htmlFor="client_company_uuid" className="text-sm font-medium">
                                        Client company
                                    </label>
                                    <p className="text-xs text-muted-foreground">
                                        Each client belongs to one company. Choose that company here, or create it by name.
                                    </p>
                                </div>
                                <SearchableSelect
                                    id="client_company_uuid"
                                    value={data.client_company_uuid}
                                    options={clientCompanies.map((company) => ({
                                        value: company.uuid,
                                        label: company.name,
                                    }))}
                                    selectedLabel={
                                        creatingCompany
                                            ? `New: ${data.client_company_name}`
                                            : undefined
                                    }
                                    placeholder="Search for a company"
                                    createLabel="Create company"
                                    onChange={(uuid) => {
                                        setData('client_company_uuid', uuid);
                                        setData('client_company_name', '');
                                    }}
                                    onCreate={(name) => {
                                        setData('client_company_uuid', NEW_COMPANY);
                                        setData('client_company_name', name);
                                    }}
                                />
                                <InputError message={errors.client_company_uuid || errors.client_company_name} />
                                {clientLeadLevelNames.includes(selectedLevelName) && (
                                    <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <input
                                            type="checkbox"
                                            checked={data.client_company_master}
                                            onChange={(e) => setData('client_company_master', e.target.checked)}
                                        />
                                        Master account of the company (the owner)
                                    </label>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    This link is one user to one company. The company name above is the name shown on the user list.
                                </p>
                            </div>
                        )}

                        <div className="flex flex-col gap-5 border-t border-emerald-200/80 pt-5 dark:border-emerald-900">
                        <div className="flex max-w-xl flex-col gap-2">
                            <InputLabel
                                htmlFor="email"
                                value="Email Address (User name)"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <EmailAddressInput
                                id="email"
                                value={data.email}
                                className="h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                onChange={(email) => setData('email', email)}
                            />
                            <p className="text-xs text-muted-foreground">
                                This address is used to sign in.
                            </p>
                            <InputError message={errors.email}/>
                            {checkingEmail && (
                                <p className="text-sm text-muted-foreground">
                                    Checking email availability...
                                </p>
                            )}
                            {emailTaken && !checkingEmail && (
                                <p className="text-sm text-destructive">
                                    This email address has already been taken.
                                </p>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {userDefaults?.password ? (
                                <button
                                    type="button"
                                    onClick={() =>
                                        setBothPasswords(
                                            userDefaults.password ?? '',
                                        )
                                    }
                                    className="inline-flex h-9 items-center gap-2 rounded-md bg-emerald-700 px-3 text-sm font-medium text-white transition hover:bg-emerald-800"
                                >
                                    <KeyRoundIcon className="size-4"/>
                                    Use default password
                                </button>
                            ) : null}
                            <button
                                type="button"
                                onClick={() => setBothPasswords(generatePassword())}
                                className="inline-flex h-9 items-center gap-2 rounded-md border border-border px-3 text-sm font-medium transition hover:bg-muted"
                            >
                                <SparklesIcon className="size-4"/>
                                Generate
                            </button>
                            <button
                                type="button"
                                disabled={data.password === ''}
                                onClick={copyPassword}
                                className="inline-flex h-9 items-center gap-2 rounded-md border border-border px-3 text-sm font-medium transition hover:bg-muted disabled:opacity-50"
                            >
                                {passwordCopied ? (
                                    <Check className="size-4"/>
                                ) : (
                                    <Copy className="size-4"/>
                                )}
                                {passwordCopied ? 'Copied' : 'Copy'}
                            </button>
                            {userDefaults?.can_manage ? (
                                <Link
                                    href={route('admin.user-defaults.edit')}
                                    className="ms-auto text-sm font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                                >
                                    {userDefaults.password
                                        ? 'Change default password'
                                        : 'Set a default password'}
                                </Link>
                            ) : null}
                        </div>
                        <div
                            className={`grid transition-[grid-template-rows,opacity] duration-200 ${
                                showPasswordRules
                                    ? 'grid-rows-[1fr] opacity-100'
                                    : 'pointer-events-none grid-rows-[0fr] opacity-0'
                            }`}
                        >
                            <div className="overflow-hidden">
                                {showPasswordRules ? (
                                    <PasswordRulesCard
                                        password={data.password}
                                        confirmation={data.password_confirmation}
                                    />
                                ) : null}
                            </div>
                        </div>
                        <div className="grid gap-5 md:grid-cols-2 max-md:overflow-x-auto max-md:overscroll-x-contain">
                            <div className="flex flex-col gap-2">
                                <InputLabel
                                    htmlFor="password"
                                    value={
                                        passwordOptional
                                            ? 'New password'
                                            : 'Password'
                                    }
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <div className="relative">
                                    <TextInput
                                        id="password"
                                        type="text"
                                        name="account-secret"
                                        value={data.password}
                                        className={`h-11 w-full border-border bg-background pe-11 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring ${showPassword ? '' : '[-webkit-text-security:disc]'}`}
                                        autoComplete="off"
                                        data-1p-ignore="true"
                                        data-lpignore="true"
                                        data-bwignore="true"
                                        placeholder={
                                            passwordOptional
                                                ? 'Leave blank to keep current password'
                                                : ''
                                        }
                                        onFocus={focusPasswordRules}
                                        onBlur={blurPasswordRules}
                                        onChange={(event) =>
                                            setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setShowPassword((current) => !current)
                                        }
                                        className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                                        aria-label={
                                            showPassword
                                                ? 'Hide password'
                                                : 'Show password'
                                        }
                                    >
                                        {showPassword ? (
                                            <EyeOff className="size-4"/>
                                        ) : (
                                            <Eye className="size-4"/>
                                        )}
                                    </button>
                                </div>
                                <InputError message={errors.password}/>
                            </div>

                            <div className="flex flex-col gap-2">
                                <InputLabel
                                    htmlFor="password_confirmation"
                                    value="Confirm password"
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <div className="relative">
                                    <TextInput
                                        id="password_confirmation"
                                        type="text"
                                        name="account-secret-confirmation"
                                        value={data.password_confirmation}
                                        className={`h-11 w-full border-border bg-background pe-11 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring ${showPasswordConfirmation ? '' : '[-webkit-text-security:disc]'}`}
                                        autoComplete="off"
                                        data-1p-ignore="true"
                                        data-lpignore="true"
                                        data-bwignore="true"
                                        onFocus={focusPasswordRules}
                                        onBlur={blurPasswordRules}
                                        onChange={(event) =>
                                            setData(
                                                'password_confirmation',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setShowPasswordConfirmation(
                                                (current) => !current,
                                            )
                                        }
                                        className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                                        aria-label={
                                            showPasswordConfirmation
                                                ? 'Hide password confirmation'
                                                : 'Show password confirmation'
                                        }
                                    >
                                        {showPasswordConfirmation ? (
                                            <EyeOff className="size-4"/>
                                        ) : (
                                            <Eye className="size-4"/>
                                        )}
                                    </button>
                                </div>
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>
                        </div>
                        </div>
                    </FormSection>

                    <FormSection icon={ContactIcon} tone="sky" title="Contact details"
                                 description="All email addresses and phone numbers for this person.">
                        <UserContactFields
                            legend="Email addresses"
                            description="Add every email for this person. One address is the primary email."
                            addLabel="Add email"
                            addAtBottom
                            placeholder="name@example.com"
                            inputType="email"
                            field="emails"
                            rows={data.emails.map((row) => ({
                                value: row.email ?? '',
                                is_primary: row.is_primary,
                            }))}
                            errors={errors}
                            onChange={(rows: UserContactRow[]) =>
                                setData(
                                    'emails',
                                    rows.map((row) => ({
                                        email: row.value,
                                        is_primary: row.is_primary,
                                    })),
                                )
                            }
                        />

                        <UserContactFields
                            legend="Phone numbers"
                            description={
                                editingSuperAdmin
                                    ? 'The primary phone number is placed in the email signature with the full name and position.'
                                    : 'Add every phone number for this person. One number is the primary phone.'
                            }
                            addLabel="Add phone"
                            addAtBottom
                            placeholder="(555) 555-0100"
                            inputType="tel"
                            field="phones"
                            rows={data.phones.map((row) => ({
                                value: row.phone ?? '',
                                country: row.country ?? 'US',
                                is_primary: row.is_primary,
                            }))}
                            errors={errors}
                            onChange={(rows: UserContactRow[]) =>
                                setData(
                                    'phones',
                                    rows.map((row) => ({
                                        phone: row.value,
                                        country: row.country ?? 'US',
                                        is_primary: row.is_primary,
                                    })),
                                )
                            }
                        />
                    </FormSection>

                    {canAssignMailbox ? (
                        <FormSection icon={PlugIcon} tone="violet" title="Microsoft 365"
                                     description="Mailbox and application settings. Super administrators only.">
                            {canAssignMailbox ? (
                                <label className="flex items-center gap-2 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        checked={hasMicrosoft}
                                        onChange={(event) =>
                                            setHasMicrosoft(event.target.checked)
                                        }
                                        className="rounded border-border text-emerald-700 focus:ring-ring"
                                    />
                                    This user has a Microsoft 365 account
                                </label>
                            ) : null}

                            {canAssignMailbox && hasMicrosoft ? (
                                <div className="flex max-w-md flex-col gap-2">
                                    <InputLabel
                                        htmlFor="microsoft-mailbox"
                                        value="Microsoft 365 mailbox"
                                        className="text-emerald-700 dark:text-emerald-300"
                                    />
                                    <EmailAddressInput
                                        id="microsoft-mailbox"
                                        value={data.microsoft_mailbox}
                                        placeholder="name@gateway-ds.com"
                                        className="h-9 w-full border-border bg-background text-sm text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                        onChange={(mailbox) =>
                                            setData('microsoft_mailbox', mailbox)
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Mail in the app is sent and read from this
                                        address. Leave it blank when this person
                                        has no mailbox. It does not change the
                                        sign-in email.
                                    </p>
                                    <InputError
                                        message={errors.microsoft_mailbox}
                                    />
                                </div>
                            ) : null}
                            {showMicrosoftCredentials ? (
                                <>
                            <div className="grid gap-5 md:grid-cols-2 max-md:overflow-x-auto max-md:overscroll-x-contain">
                                <div className="md:col-span-2">
                                    <h3 className="text-sm font-semibold text-emerald-700 dark:text-emerald-300">
                                        Microsoft 365 application
                                    </h3>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        These credentials are used when this super
                                        administrator sends or reads mail. Leave
                                        the secret value blank to keep the saved
                                        one. The Secret ID is not the secret value.
                                    </p>
                                </div>
                                <CopyableIdInput
                                    id="microsoft-tenant-id"
                                    label="Tenant ID"
                                    value={data.microsoft_tenant_id}
                                    placeholder="Leave blank to use the server tenant"
                                    error={errors.microsoft_tenant_id}
                                    onChange={(tenantId) =>
                                        setData('microsoft_tenant_id', tenantId)
                                    }
                                />
                                <CopyableIdInput
                                    id="microsoft-client-id"
                                    label="Application (client) ID"
                                    value={data.microsoft_client_id}
                                    placeholder="Leave blank to use the server application"
                                    error={errors.microsoft_client_id}
                                    onChange={(clientId) =>
                                        setData('microsoft_client_id', clientId)
                                    }
                                />
                                <CopyableIdInput
                                    id="microsoft-client-secret-id"
                                    label="Secret ID"
                                    value={data.microsoft_client_secret_id}
                                    placeholder="Secret ID from Azure"
                                    error={errors.microsoft_client_secret_id}
                                    onChange={(secretId) =>
                                        setData(
                                            'microsoft_client_secret_id',
                                            secretId,
                                        )
                                    }
                                />
                                <div className="flex flex-col gap-2">
                                    <InputLabel
                                        htmlFor="microsoft-client-secret"
                                        value="Secret value"
                                        className="text-emerald-700 dark:text-emerald-300"
                                    />
                                    <div className="relative">
                                        <TextInput
                                            id="microsoft-client-secret"
                                            type="text"
                                            name="mailbox-secret"
                                            value={data.microsoft_client_secret}
                                            className={`h-9 w-full border-border bg-background pe-11 text-sm text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring ${showMicrosoftSecret ? '' : '[-webkit-text-security:disc]'}`}
                                            autoComplete="off"
                                            data-1p-ignore="true"
                                            data-lpignore="true"
                                            data-bwignore="true"
                                            placeholder={
                                                microsoftSecretSaved
                                                    ? 'Saved. Leave blank to keep it'
                                                    : 'Paste the secret value'
                                            }
                                            onChange={(event) =>
                                                setData(
                                                    'microsoft_client_secret',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setShowMicrosoftSecret(
                                                    (current) => !current,
                                                )
                                            }
                                            className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                                            aria-label={
                                                showMicrosoftSecret
                                                    ? 'Hide Microsoft secret'
                                                    : 'Show Microsoft secret'
                                            }
                                        >
                                            {showMicrosoftSecret ? (
                                                <EyeOff className="size-4"/>
                                            ) : (
                                                <Eye className="size-4"/>
                                            )}
                                        </button>
                                    </div>
                                    <InputError
                                        message={errors.microsoft_client_secret}
                                    />
                                    {microsoftSecretSaved ? (
                                        <label className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    data.remove_microsoft_client_secret
                                                }
                                                onChange={(event) =>
                                                    setData(
                                                        'remove_microsoft_client_secret',
                                                        event.target.checked,
                                                    )
                                                }
                                                className="rounded border-border text-emerald-700 focus:ring-ring"
                                            />
                                            Remove the saved secret value
                                        </label>
                                    ) : null}
                                </div>
                            </div>
                                </>
                            ) : null}
                        </FormSection>
                    ) : null}

                </form>
            </CardContent>
        </Card>
    );
}
