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
import { OverrideSwitch } from '@/Pages/Admin/Users/Partials/UserPermissionOverrides';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {Link, useForm, usePage} from '@inertiajs/react';
import { PageProps } from '@/types';
import {
    Check,
    ChevronDownIcon,
    ContactIcon,
    Copy,
    Eye,
    EyeOff,
    GlobeIcon,
    KeyRoundIcon,
    PlugIcon,
    SmartphoneIcon,
    SparklesIcon,
    Undo2Icon,
    UserRoundIcon,
} from 'lucide-react';
import {ChangeEvent, FormEventHandler, useEffect, useMemo, useRef, useState} from 'react';

const clientLevelNames = ['Client', 'Client View', 'Client Manager', 'Client Administrator', 'Client Project Manager', 'Client Viewer', 'Client Coordinator', 'Client Admin', 'Client Coordinator / PM', 'Client Approver / Admin'];
const clientLeadLevelNames = ['Client Manager', 'Client Administrator', 'Client Coordinator', 'Client Admin', 'Client Coordinator / PM', 'Client Approver / Admin'];
const systemLevelNames = ['Super Admin', 'Super Administrator', 'Administrator', 'Admin', 'Sales Manager', 'Super Sales Manager', 'Sales / Account Manager', 'Office Administrator', 'Operations / Branch Manager'];

type UserScope = 'system' | 'internal' | 'client';

const levelIsClient = (level?: { name: string; parent_name?: string | null; scope?: string | null }) =>
    Boolean(
        level &&
            (level.scope === 'client' ||
                clientLevelNames.includes(level.name) ||
                (level.parent_name != null && clientLevelNames.includes(level.parent_name))),
    );

const levelScope = (level?: { name: string; parent_name?: string | null; scope?: string | null }): UserScope => {
    if (levelIsClient(level)) {
        return 'client';
    }

    if (level?.scope === 'system' || (level && systemLevelNames.includes(level.name))) {
        return 'system';
    }

    return 'internal';
};

type Level = {
    id: number;
    uuid: string;
    name: string;
    description?: string | null;
    scope?: string | null;
    parent_id?: number | null;
    parent_name?: string | null;
    permissions?: Record<string, boolean>;
    mobile_permissions?: Record<string, boolean>;
};

type OverrideValue = boolean | null;

const clientPermissionKeys = [
    'view-client-portal',
    'view-assigned-projects',
    'view-client-job-progress',
    'view-project-photos',
    'view-project-videos',
    'upload-project-photos',
    'post-project-inquiries',
    'view-client-quotations',
    'approve-client-quotations',
    'manage-client-team',
];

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
    additional_level_ids: number[];
    user_scope: UserScope;
    client_company_uuid: string;
    client_company_name: string;
    client_company_master: boolean;
    client_all_projects: boolean;
    client_project_uuids: string[];
    permission_overrides: Record<string, OverrideValue>;
    mobile_permission_overrides: Record<string, OverrideValue>;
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
    canManageClientUsers?: boolean;
    canManageIndividualPermissions?: boolean;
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
    clientCompanies?: { uuid: string; name: string; projects?: { uuid: string; name: string }[] }[];
    companies?: { id: number; name: string; company_type?: string | null; is_client?: boolean; client_portal_enabled?: boolean }[];
    parentCompany?: { id: number; name: string; company_type: string; contact_company_id?: number | null } | null;
    employees?: {
        uuid: string;
        name: string;
        email?: string | null;
        job_title?: string | null;
        department?: string | null;
        status?: string | null;
        status_label: string;
        contact_company_id?: number | null;
        user_id?: number | null;
    }[];
    additionalLevelIds?: number[];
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

export default function UserForm({
                                     userId,
                                     levels,
                                     languages,
                                     accessPermissions = [],
                                     canCreateUserLevel = false,
                                     canManageClientUsers = false,
                                     canManageIndividualPermissions = false,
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
                                     parentCompany = null,
                                     employees = [],
                                     additionalLevelIds = [],
                                     timezones = [],
                                 }: UserFormProps) {
    const { auth } = usePage<PageProps>().props;
    const loggedInCanManageClientUsers = canManageClientUsers || Boolean(auth.can?.manageClientUsers);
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
            additional_level_ids: initialValues.additional_level_ids ?? additionalLevelIds,
            user_scope: initialValues.user_scope
                ?? (initialValues.level_id || userDefaults?.level_id
                    ? levelScope(levels.find((level) => String(level.id) === String(initialValues.level_id ?? userDefaults?.level_id ?? '')))
                    : 'system'),
            client_company_uuid: initialValues.client_company_uuid ?? '',
            client_company_name: '',
            client_company_master: initialValues.client_company_master ?? false,
            client_all_projects: initialValues.client_all_projects ?? true,
            client_project_uuids: initialValues.client_project_uuids ?? [],
            permission_overrides: Object.fromEntries(
                clientPermissionKeys.map((key) => [
                    key,
                    Object.prototype.hasOwnProperty.call(initialValues.permission_overrides ?? {}, key)
                        ? (initialValues.permission_overrides?.[key] ?? null)
                        : null,
                ]),
            ),
            mobile_permission_overrides: Object.fromEntries(
                clientPermissionKeys.map((key) => [
                    key,
                    Object.prototype.hasOwnProperty.call(initialValues.mobile_permission_overrides ?? {}, key)
                        ? (initialValues.mobile_permission_overrides?.[key] ?? null)
                        : null,
                ]),
            ),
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
    const isClientLevel = data.user_scope === 'client' || levelIsClient(selectedLevel);
    const clientPortalLevelNames = ['Client Admin', 'Client Coordinator', 'Client Viewer'];
    const scopedLevels = levels.filter((level) => {
        if (level.name === 'Client') {
            return false;
        }

        if (data.user_scope === 'client') {
            return clientPortalLevelNames.includes(level.name);
        }

        return levelScope(level) === data.user_scope;
    });
    const selectedClientCompany = clientCompanies.find((company) => company.uuid === data.client_company_uuid) ?? null;
    const selectedCompanyId = data.user_scope === 'system'
        ? (data.company_id || (parentCompany?.contact_company_id ? String(parentCompany.contact_company_id) : ''))
        : data.company_id;
    const companyEmployees = employees.filter((employee) =>
        selectedCompanyId !== '' && String(employee.contact_company_id ?? '') === selectedCompanyId,
    );
    const selectedEmployee = companyEmployees.find((employee) => employee.uuid === data.employee_uuid)
        ?? employees.find((employee) => employee.uuid === data.employee_uuid)
        ?? null;
    const chooseEmployee = (uuid: string, fillEmpty: boolean) => {
        const employee = employees.find((item) => item.uuid === uuid) ?? null;

        setData((current) => ({
            ...current,
            employee_uuid: uuid,
            name: fillEmpty && employee && current.name.trim() === ''
                ? employee.name
                : current.name,
            job_title: fillEmpty && employee && current.job_title.trim() === ''
                ? (employee.job_title ?? '')
                : current.job_title,
        }));
    };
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
    const [timezoneOpen, setTimezoneOpen] = useState(false);
    const timezoneRoot = useRef<HTMLDivElement>(null);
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
    const selectedTimezone = timezones.find(
        (zone) => zone.id === data.timezone || (zone.aliases ?? []).includes(data.timezone),
    ) ?? null;
    const companyOptions = useMemo(() => {
        const options = companies.map((company) => ({
            id: company.id,
            name: `${company.name} · ${company.is_client || company.company_type === 'client' ? 'Client' : 'Company'}`,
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
        setData((current) => {
            const selected = employees.find((employee) => employee.uuid === current.employee_uuid);
            const keepEmployee = selected && String(selected.contact_company_id ?? '') === next.id;

            return {
                ...current,
                company_id: next.id,
                company_name: next.name,
                employee_uuid: keepEmployee ? current.employee_uuid : '',
            };
        });
    };
    const applyScope = (scope: UserScope) => {
        const nextLevels = levels.filter((level) => {
            if (level.name === 'Client') {
                return false;
            }

            if (scope === 'client') {
                return clientPortalLevelNames.includes(level.name);
            }

            return levelScope(level) === scope;
        });
        const currentLevel = levels.find((level) => String(level.id) === data.level_id);
        const currentCompatible = Boolean(
            currentLevel
            && currentLevel.name !== 'Client'
            && (scope === 'client'
                ? clientPortalLevelNames.includes(currentLevel.name)
                : levelScope(currentLevel) === scope),
        );
        const preferred = scope === 'client'
            ? nextLevels.find((level) => level.name === 'Client Viewer') ?? nextLevels[0]
            : nextLevels[0];
        const nextLevelId = currentCompatible
            ? data.level_id
            : (preferred ? String(preferred.id) : '');
        const nextLevelName = levels.find((level) => String(level.id) === nextLevelId)?.name ?? '';
        const nextIsSuperAdmin = superAdminLevelNames.includes(nextLevelName);
        const nextCompanyId = '';
        const nextCompanyName = scope === 'system' && !nextIsSuperAdmin
            ? (parentCompany?.name ?? '')
            : '';

        companyDraft.current = {
            id: nextCompanyId,
            name: nextCompanyName,
        };
        setData((current) => ({
            ...current,
            user_scope: scope,
            level_id: nextLevelId,
            additional_level_ids: scope === 'client' || scope === 'internal' || nextIsSuperAdmin
                ? []
                : current.additional_level_ids.filter((id) => {
                    const extra = levels.find((level) => level.id === id);

                    if (!extra || extra.name === 'Client' || levelIsClient(extra) || String(extra.id) === nextLevelId) {
                        return false;
                    }

                    const extraScope = levelScope(extra);

                    return extraScope === scope
                        || (scope === 'system' && extraScope === 'internal')
                        || (scope === 'internal' && extraScope === 'system');
                }),
            client_company_uuid: scope === 'client' ? current.client_company_uuid : '',
            client_company_name: scope === 'client' ? current.client_company_name : '',
            client_company_master: scope === 'client' ? current.client_company_master : false,
            client_all_projects: scope === 'client' ? current.client_all_projects : true,
            client_project_uuids: scope === 'client' ? current.client_project_uuids : [],
            company_id: nextCompanyId,
            company_name: nextCompanyName,
            employee_uuid: scope === 'client' || scope === 'internal' || nextIsSuperAdmin ? '' : current.employee_uuid,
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
        } else {
            rest.client_company_name = '';
        }

        rest.company_id = companyDraft.current.id;
        rest.company_name = companyDraft.current.name;

        if (formData.user_scope === 'system' && parentCompany?.name && !superAdminLevelNames.includes(levelName)) {
            rest.company_name = rest.company_name || parentCompany.name;
            rest.company_id = rest.company_id || (parentCompany.contact_company_id ? String(parentCompany.contact_company_id) : rest.company_id);
        }

        if (superAdminLevelNames.includes(levelName)) {
            rest.additional_level_ids = [];
            rest.company_id = '';
            rest.company_name = '';
            rest.employee_uuid = '';
        }

        if (formData.user_scope === 'internal' || levelScope(selected) === 'internal') {
            rest.additional_level_ids = [];
            rest.company_id = '';
            rest.company_name = '';
            rest.employee_uuid = '';
        }

        if (formData.user_scope === 'client' && (canManageIndividualPermissions || loggedInCanManageClientUsers)) {
            rest.permission_overrides = Object.fromEntries(
                Object.entries(formData.permission_overrides).filter(([, value]) => value !== null),
            );
            rest.mobile_permission_overrides = Object.fromEntries(
                Object.entries(formData.mobile_permission_overrides).filter(([, value]) => value !== null),
            );
        } else {
            delete rest.permission_overrides;
            delete rest.mobile_permission_overrides;
        }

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
        const close = (event: MouseEvent) => {
            if (!timezoneRoot.current?.contains(event.target as Node)) {
                setTimezoneOpen(false);
            }
        };

        document.addEventListener('mousedown', close);

        return () => document.removeEventListener('mousedown', close);
    }, []);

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

                        <div className="grid gap-5 overflow-visible md:grid-cols-2">
                            <div className="flex flex-col gap-2 md:col-span-2 md:max-w-md">
                                <CreatableSelect
                                    id="language_id"
                                    label="Preferred language"
                                    value={data.language_id}
                                    options={languages}
                                    optionsProp="languages"
                                    createRoute={route('admin.languages.store')}
                                    allowCreate
                                    showCreateFooter
                                    entityLabel="language"
                                    placeholder="Choose a language"
                                    hint="Choose an existing language or add one."
                                    error={errors.language_id}
                                    onChange={(languageId) =>
                                        setData('language_id', languageId)
                                    }
                                />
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
                                    className="h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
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

                            <div className="flex flex-col gap-2">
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
                                    className="h-11"
                                    onChange={(country) => {
                                        setTimezoneCountry(country);
                                        setTimezoneQuery('');
                                        setTimezoneOpen(false);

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

                            <div className="relative flex flex-col gap-2 md:col-span-2" ref={timezoneRoot}>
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
                                <button
                                    type="button"
                                    id="timezone"
                                    aria-expanded={timezoneOpen}
                                    aria-haspopup="listbox"
                                    onClick={() => setTimezoneOpen((current) => !current)}
                                    className="flex min-h-11 w-full items-center justify-between gap-3 rounded-md border border-border bg-background px-3 py-2 text-left text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring"
                                >
                                    {selectedTimezone ? (
                                        <span className="min-w-0 flex-1">
                                            <span className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                                                <span className="font-medium text-foreground">{selectedTimezone.city}</span>
                                                {selectedTimezone.offset ? (
                                                    <span className="text-xs text-muted-foreground">{selectedTimezone.offset}</span>
                                                ) : null}
                                            </span>
                                            {selectedTimezone.coverage ? (
                                                <span className="mt-0.5 block text-xs text-muted-foreground">{selectedTimezone.coverage}</span>
                                            ) : null}
                                        </span>
                                    ) : (
                                        <span className="text-muted-foreground">Select a timezone</span>
                                    )}
                                    <ChevronDownIcon className={`size-4 shrink-0 text-muted-foreground ${timezoneOpen ? 'rotate-180' : ''}`} />
                                </button>
                                {timezoneOpen ? (
                                    <div className="absolute top-full z-50 mt-1 w-full rounded-md border border-border bg-popover p-2 shadow-md">
                                        {timezoneRows.length > 8 ? (
                                            <TextInput
                                                id="timezone_search"
                                                value={timezoneQuery}
                                                className="mb-2 h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                                placeholder="Search timezones"
                                                onChange={(event) => setTimezoneQuery(event.target.value)}
                                            />
                                        ) : null}
                                        <div
                                            role="listbox"
                                            aria-labelledby="timezone"
                                            className="flex max-h-80 flex-col gap-1 overflow-y-auto"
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
                                                            onChange={() => {
                                                                setData('timezone', selected ? '' : zone.id);
                                                                if (!selected) {
                                                                    setTimezoneOpen(false);
                                                                    setTimezoneQuery('');
                                                                }
                                                            }}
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
                                            <p className="mt-2 px-1 text-xs text-muted-foreground">
                                                Hawaii stays on UTC−10. The asterisk marks the Aleutian Islands, which move to UTC−9 during daylight time.
                                            </p>
                                        ) : null}
                                    </div>
                                ) : null}
                                <InputError message={errors.timezone}/>
                            </div>
                        </div>
                    </FormSection>

                    <FormSection icon={KeyRoundIcon} tone="emerald" title="Access and password"
                                 description="User scope, company, user level, sign-in email, password, and account status."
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
                        <div className="flex flex-col gap-5">
                            <div>
                                <h4 className="text-sm font-semibold text-emerald-700 dark:text-emerald-300">User scope</h4>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Choose the account type. Company, user level, and client project access follow that choice.
                                </p>
                            </div>
                        <div className={`grid gap-3 ${loggedInCanManageClientUsers ? 'md:grid-cols-3' : 'md:grid-cols-2'}`}>
                            {([
                                ['system', 'System / Parent Company Staff', 'Gateway Door Systems staff who manage the platform and sales.'],
                                ['internal', 'Company / Field User', 'Project Manager, Foreman, and Journey Employee assigned to a company.'],
                                ['client', 'Client User', 'External client company access to that company’s projects only.'],
                            ] as const).filter(([scope]) => scope !== 'client' || loggedInCanManageClientUsers).map(([scope, title, description]) => (
                                <button
                                    key={scope}
                                    type="button"
                                    onClick={() => applyScope(scope)}
                                    className={`rounded-xl border p-4 text-left shadow-sm transition ${
                                        data.user_scope === scope
                                            ? 'border-emerald-600 bg-emerald-50 dark:bg-emerald-950/40'
                                            : 'border-border bg-card hover:bg-muted/40'
                                    }`}
                                >
                                    <p className="text-sm font-semibold text-foreground">{title}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">{description}</p>
                                </button>
                            ))}
                        </div>
                        {data.user_scope === 'system' && !editingSuperAdmin ? (
                            <div className="flex flex-col gap-2 md:max-w-md">
                                <CreatableSelect
                                    id="company_name"
                                    label="Company"
                                    value={data.company_id !== '' ? data.company_id : data.company_name}
                                    options={companyOptions}
                                    allowCreate={false}
                                    keepTypedValue={false}
                                    entityLabel="company"
                                    placeholder="Parent company"
                                    hint="Choose a saved company. A client company switches this form to Client Portal levels."
                                    error={errors.company_name || errors.company_id}
                                    onChange={(id, option) => {
                                        const company = companies.find((item) => String(item.id) === id);
                                        if (company?.is_client || company?.company_type === 'client') {
                                            const match = clientCompanies.find((item) => item.name === company.name);
                                            applyScope('client');
                                            if (match) {
                                                setData((current) => ({
                                                    ...current,
                                                    client_company_uuid: match.uuid,
                                                    client_company_name: '',
                                                }));
                                            }
                                            return;
                                        }

                                        assignCompany(id, option);
                                    }}
                                />
                            </div>
                        ) : null}
                        {data.user_scope === 'system' && parentCompany && !editingSuperAdmin ? (
                            <p className="rounded-lg border border-border bg-muted/20 px-3 py-2 text-sm text-muted-foreground">
                                Parent company: <span className="font-medium text-foreground">{parentCompany.name}</span>
                            </p>
                        ) : null}
                        <UserLevelSelect
                            id="level_id"
                            value={data.level_id}
                            levels={scopedLevels}
                            permissions={accessPermissions}
                            canCreate={canCreateUserLevel}
                            emptyLabel="Select a user level"
                            error={errors.level_id}
                            onChange={(levelId) => {
                                const nextLevel = levels.find((level) => String(level.id) === levelId);
                                const nextIsSuperAdmin = superAdminLevelNames.includes(nextLevel?.name ?? '');
                                const nextIsInternal = levelScope(nextLevel) === 'internal';
                                if (nextIsSuperAdmin || nextIsInternal) {
                                    companyDraft.current = { id: '', name: '' };
                                }
                                setData((current) => ({
                                    ...current,
                                    level_id: levelId,
                                    additional_level_ids: nextIsSuperAdmin || nextIsInternal
                                        ? []
                                        : current.additional_level_ids,
                                    permission_overrides: Object.fromEntries(clientPermissionKeys.map((key) => [key, null])),
                                    mobile_permission_overrides: Object.fromEntries(clientPermissionKeys.map((key) => [key, null])),
                                    company_id: nextIsSuperAdmin || nextIsInternal ? '' : current.company_id,
                                    company_name: nextIsSuperAdmin || nextIsInternal ? '' : current.company_name,
                                    employee_uuid: nextIsSuperAdmin || nextIsInternal ? '' : current.employee_uuid,
                                }));
                            }}
                        />
                        {data.user_scope === 'system' && !editingSuperAdmin && (
                            <div className="flex flex-col gap-2 rounded-lg border border-border bg-muted/20 p-4">
                                <p className="text-sm font-medium">Additional user levels</p>
                                <p className="text-xs text-muted-foreground">
                                    Assign another compatible level this login can switch to. Client users cannot receive system or field levels.
                                </p>
                                <div className="flex flex-col gap-2">
                                    {levels
                                        .filter((level) => {
                                            if (String(level.id) === data.level_id || level.name === 'Client' || levelIsClient(level)) {
                                                return false;
                                            }

                                            const extraScope = levelScope(level);

                                            return extraScope === 'system' || extraScope === 'internal';
                                        })
                                        .map((level) => {
                                            const checked = data.additional_level_ids.includes(level.id);

                                            return (
                                                <label key={level.id} className="flex items-start gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1"
                                                        checked={checked}
                                                        onChange={() =>
                                                            setData(
                                                                'additional_level_ids',
                                                                checked
                                                                    ? data.additional_level_ids.filter((id) => id !== level.id)
                                                                    : [...data.additional_level_ids, level.id],
                                                            )
                                                        }
                                                    />
                                                    <span>
                                                        <span className="block">{level.name}</span>
                                                        {level.description ? (
                                                            <span className="block text-xs text-muted-foreground">{level.description}</span>
                                                        ) : null}
                                                    </span>
                                                </label>
                                            );
                                        })}
                                </div>
                                <InputError message={errors.additional_level_ids} />
                            </div>
                        )}

                        {data.user_scope === 'system' && !editingSuperAdmin ? (
                        <div className="flex w-full flex-col gap-3 rounded-lg border border-border bg-muted/20 p-4">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="text-sm font-medium">Company employees</p>
                                    <p className="text-xs text-muted-foreground">
                                        Employees who belong to the selected company. Choose the employee record for this login.
                                    </p>
                                </div>
                                <Link
                                    href={route('admin.employees.index')}
                                    className="shrink-0 text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                                >
                                    View employees
                                </Link>
                            </div>
                            {selectedCompanyId === '' ? (
                                <p className="text-sm text-muted-foreground">Choose a company to see its employees.</p>
                            ) : companyEmployees.length === 0 ? (
                                <p className="text-sm text-muted-foreground">No employees belong to this company yet.</p>
                            ) : (
                                <div className="flex max-h-72 flex-col gap-1 overflow-y-auto rounded-md border border-border bg-background p-1.5">
                                    <label className="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-2 text-sm hover:bg-muted/50">
                                        <input
                                            type="checkbox"
                                            className="size-4 accent-emerald-600"
                                            checked={data.employee_uuid === ''}
                                            onChange={() => chooseEmployee('', false)}
                                        />
                                        No employee selected
                                    </label>
                                    {companyEmployees.map((employee) => {
                                        const taken = Boolean(employee.user_id && employee.user_id !== userId);
                                        const checked = data.employee_uuid === employee.uuid;

                                        return (
                                            <label
                                                key={employee.uuid}
                                                className={`flex items-start gap-3 rounded-md px-2.5 py-2 text-sm ${
                                                    taken ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:bg-muted/50'
                                                } ${checked ? 'bg-emerald-500/15 ring-1 ring-emerald-600/40' : ''}`}
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="mt-1 size-4 shrink-0 accent-emerald-600"
                                                    checked={checked}
                                                    disabled={taken}
                                                    onChange={() => chooseEmployee(checked ? '' : employee.uuid, true)}
                                                />
                                                <span className="min-w-0 flex-1">
                                                    <span className="font-medium text-foreground">{employee.name}</span>
                                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                                        {[employee.job_title, employee.email, employee.status_label, taken ? 'Already connected to another login' : null]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </span>
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                            )}
                            <InputError message={errors.employee_uuid || errors.employee_id}/>
                        </div>
                        ) : null}

                        {isClientLevel && (
                            <div className="flex w-full flex-col gap-3 rounded-lg border border-border bg-muted/20 p-4">
                                <div>
                                    <label htmlFor="client_company_uuid" className="text-sm font-medium">
                                        Client company
                                    </label>
                                    <p className="text-xs text-muted-foreground">
                                        Choose a company marked as Client with portal access. Add new users for that company on the company add or update screen.
                                    </p>
                                </div>
                                <SearchableSelect
                                    id="client_company_uuid"
                                    value={data.client_company_uuid}
                                    options={clientCompanies.map((company) => ({
                                        value: company.uuid,
                                        label: company.name,
                                    }))}
                                    placeholder="Search for a client company"
                                    onChange={(uuid) => {
                                        setData('client_company_uuid', uuid);
                                        setData('client_company_name', '');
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
                                <div className="flex flex-col gap-2">
                                    <div>
                                        <p className="text-sm font-medium">Project assignment</p>
                                        <p className="text-xs text-muted-foreground">
                                            Choose which company projects this login can open. What they can do on those projects comes from the user level.
                                        </p>
                                    </div>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        <button
                                            type="button"
                                            onClick={() => setData('client_all_projects', true)}
                                            className={`rounded-lg border px-3 py-2 text-left text-sm ${
                                                data.client_all_projects
                                                    ? 'border-emerald-600 bg-emerald-500/10'
                                                    : 'border-border bg-background'
                                            }`}
                                        >
                                            <span className="font-medium">Every linked project</span>
                                            <span className="mt-0.5 block text-xs text-muted-foreground">
                                                Open all projects assigned to this client company.
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setData('client_all_projects', false)}
                                            className={`rounded-lg border px-3 py-2 text-left text-sm ${
                                                !data.client_all_projects
                                                    ? 'border-emerald-600 bg-emerald-500/10'
                                                    : 'border-border bg-background'
                                            }`}
                                        >
                                            <span className="font-medium">Selected projects only</span>
                                            <span className="mt-0.5 block text-xs text-muted-foreground">
                                                Limit this login to the projects checked below.
                                            </span>
                                        </button>
                                    </div>
                                    {!data.client_all_projects && (
                                        <div className="flex flex-col gap-2 rounded-md border border-border bg-background p-3">
                                            {(selectedClientCompany?.projects ?? []).length === 0 ? (
                                                <p className="text-xs text-muted-foreground">No projects are linked to this company yet.</p>
                                            ) : (
                                                selectedClientCompany?.projects?.map((project) => {
                                                    const checked = data.client_project_uuids.includes(project.uuid);

                                                    return (
                                                        <label key={project.uuid} className="flex items-center gap-2 text-sm">
                                                            <input
                                                                type="checkbox"
                                                                checked={checked}
                                                                onChange={() =>
                                                                    setData(
                                                                        'client_project_uuids',
                                                                        checked
                                                                            ? data.client_project_uuids.filter((uuid) => uuid !== project.uuid)
                                                                            : [...data.client_project_uuids, project.uuid],
                                                                    )
                                                                }
                                                            />
                                                            {project.name}
                                                        </label>
                                                    );
                                                })
                                            )}
                                        </div>
                                    )}
                                </div>
                                <div className="flex flex-col gap-2 rounded-md border border-border bg-background p-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-medium">Individual permission overrides</p>
                                            <p className="text-xs text-muted-foreground">
                                                {selectedLevel
                                                    ? `This login inherits permissions from ${selectedLevel.name}. Override only the exceptions for this user.`
                                                    : 'Choose a client user level to see and override its permissions.'}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-3">
                                            {(canManageIndividualPermissions || loggedInCanManageClientUsers) && selectedLevel ? (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setData((current) => ({
                                                            ...current,
                                                            permission_overrides: Object.fromEntries(clientPermissionKeys.map((key) => [key, null])),
                                                            mobile_permission_overrides: Object.fromEntries(clientPermissionKeys.map((key) => [key, null])),
                                                        }))
                                                    }
                                                    className="inline-flex items-center gap-1 text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                                                >
                                                    <Undo2Icon className="size-3.5" />
                                                    Reset to level
                                                </button>
                                            ) : null}
                                            {canCreateUserLevel && selectedLevel?.uuid ? (
                                                <Link
                                                    href={route('admin.access-control.edit', { level: selectedLevel.uuid })}
                                                    className="text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                                                >
                                                    Open Access Control
                                                </Link>
                                            ) : null}
                                        </div>
                                    </div>
                                    {selectedLevel ? (
                                        <div className="overflow-hidden rounded-md border border-border">
                                            <div className="flex items-center justify-between gap-4 border-b border-border bg-muted/40 px-3 py-2">
                                                <p className="text-xs font-medium text-muted-foreground">Client portal permissions</p>
                                                <div className="flex items-center gap-8 text-xs font-medium text-muted-foreground">
                                                    <span className="flex items-center gap-1.5">
                                                        <GlobeIcon className="size-3.5" />
                                                        Website
                                                    </span>
                                                    <span className="flex items-center gap-1.5">
                                                        <SmartphoneIcon className="size-3.5" />
                                                        Mobile
                                                    </span>
                                                </div>
                                            </div>
                                            <ul className="divide-y divide-border">
                                                {(() => {
                                                    const items = accessPermissions.filter((permission) => clientPermissionKeys.includes(permission.key));
                                                    const itemKeys = new Set(items.map((item) => item.key));
                                                    const roots = items.filter((item) => !item.parent_key || !itemKeys.has(item.parent_key));
                                                    const ordered = roots.flatMap((root) => [
                                                        root,
                                                        ...items.filter((item) => item.parent_key === root.key),
                                                    ]);

                                                    return ordered.map((permission) => {
                                                        const isChild = Boolean(permission.parent_key && itemKeys.has(permission.parent_key));
                                                        const websiteInherited = Boolean(selectedLevel.permissions?.[permission.key]);
                                                        const mobileInherited = Boolean(selectedLevel.mobile_permissions?.[permission.key] ?? websiteInherited);
                                                        const websiteEffective = data.permission_overrides[permission.key] ?? websiteInherited;

                                                        return (
                                                            <li
                                                                key={permission.key}
                                                                className={`grid grid-cols-1 items-center gap-3 px-3 py-3 md:grid-cols-[minmax(12rem,1fr)_9rem_9rem] ${
                                                                    isChild ? 'bg-muted/15 md:pl-8' : ''
                                                                }`}
                                                            >
                                                                <div className="min-w-0">
                                                                    <p className="text-sm font-medium text-foreground">{permission.name}</p>
                                                                    <p className="text-xs text-muted-foreground">{permission.description}</p>
                                                                </div>
                                                                {(canManageIndividualPermissions || loggedInCanManageClientUsers) ? (
                                                                    <>
                                                                        <OverrideSwitch
                                                                            label={`${permission.name} website permission`}
                                                                            value={data.permission_overrides[permission.key] ?? null}
                                                                            inherited={websiteInherited}
                                                                            onChange={(value) =>
                                                                                setData('permission_overrides', {
                                                                                    ...data.permission_overrides,
                                                                                    [permission.key]: value,
                                                                                })
                                                                            }
                                                                        />
                                                                        <OverrideSwitch
                                                                            label={`${permission.name} mobile permission`}
                                                                            value={data.mobile_permission_overrides[permission.key] ?? null}
                                                                            inherited={mobileInherited}
                                                                            onChange={(value) => {
                                                                                if (value === true && !websiteEffective) {
                                                                                    setData((current) => ({
                                                                                        ...current,
                                                                                        permission_overrides: {
                                                                                            ...current.permission_overrides,
                                                                                            [permission.key]: true,
                                                                                        },
                                                                                        mobile_permission_overrides: {
                                                                                            ...current.mobile_permission_overrides,
                                                                                            [permission.key]: value,
                                                                                        },
                                                                                    }));
                                                                                    return;
                                                                                }

                                                                                setData('mobile_permission_overrides', {
                                                                                    ...data.mobile_permission_overrides,
                                                                                    [permission.key]: value,
                                                                                });
                                                                            }}
                                                                        />
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <p className="text-xs font-medium text-muted-foreground">
                                                                            Website: {websiteInherited ? 'Allowed' : 'Off'}
                                                                        </p>
                                                                        <p className="text-xs font-medium text-muted-foreground">
                                                                            Mobile: {mobileInherited ? 'Allowed' : 'Off'}
                                                                        </p>
                                                                    </>
                                                                )}
                                                            </li>
                                                        );
                                                    });
                                                })()}
                                            </ul>
                                        </div>
                                    ) : null}
                                </div>
                            </div>
                        )}
                        </div>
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
