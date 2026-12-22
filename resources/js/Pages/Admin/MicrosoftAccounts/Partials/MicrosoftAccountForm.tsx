import EmailAddressInput from '@/Components/EmailAddressInput';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { useForm } from '@inertiajs/react';
import { EyeIcon, EyeOffIcon, PlugIcon } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

export type MicrosoftAccountPayload = {
    uuid: string;
    username: string;
    mailbox?: string | null;
    tenant_id?: string | null;
    client_id?: string | null;
    client_secret_id?: string | null;
    secret_saved?: boolean;
};

type MicrosoftAccountFormProps = {
    action: string;
    method?: 'post' | 'patch';
    title: string;
    description: string;
    account?: MicrosoftAccountPayload;
};

export default function MicrosoftAccountForm({
    action,
    method = 'post',
    title,
    description,
    account,
}: MicrosoftAccountFormProps) {
    const { data, setData, post, patch, processing, errors } = useForm({
        username: account?.username ?? '',
        mailbox: account?.mailbox ?? '',
        tenant_id: account?.tenant_id ?? '',
        client_id: account?.client_id ?? '',
        client_secret_id: account?.client_secret_id ?? '',
        client_secret: '',
        remove_client_secret: false,
    });
    const [showSecret, setShowSecret] = useState(false);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (method === 'patch') {
            patch(action);
            return;
        }

        post(action);
    };

    return (
        <form
            onSubmit={submit}
            className="flex w-full min-w-0 max-w-full flex-col gap-6 pr-4 pb-28 sm:pr-20 lg:pb-6"
        >
            <Card className="border-0 bg-transparent p-0 shadow-none ring-0">
                <CardHeader className="px-0">
                    <CardTitle>{title}</CardTitle>
                    <CardDescription>{description}</CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col gap-5 px-0">
                    <section className="grid gap-5 rounded-xl border border-violet-200 bg-violet-50/70 p-5 md:grid-cols-2 dark:border-violet-900/60 dark:bg-violet-950/30">
                        <h3 className="flex items-center gap-2 text-base font-semibold text-foreground md:col-span-2">
                            <PlugIcon
                                className="size-5 text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                            />
                            Microsoft 365 account
                        </h3>
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor="microsoft-account-username"
                                value="Microsoft 365 user name"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <EmailAddressInput
                                id="microsoft-account-username"
                                value={data.username}
                                placeholder="name@gateway-ds.com"
                                className="h-11 w-full border-border bg-background text-foreground"
                                onChange={(username) =>
                                    setData('username', username)
                                }
                            />
                            <InputError message={errors.username} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor="microsoft-account-mailbox"
                                value="Mailbox"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <EmailAddressInput
                                id="microsoft-account-mailbox"
                                value={data.mailbox}
                                placeholder="name@gateway-ds.com"
                                className="h-11 w-full border-border bg-background text-foreground"
                                onChange={(mailbox) =>
                                    setData('mailbox', mailbox)
                                }
                            />
                            <InputError message={errors.mailbox} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor="microsoft-account-tenant"
                                value="Tenant ID"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <TextInput
                                id="microsoft-account-tenant"
                                value={data.tenant_id}
                                className="h-11 w-full border-border bg-background text-foreground"
                                onChange={(event) =>
                                    setData('tenant_id', event.target.value)
                                }
                            />
                            <InputError message={errors.tenant_id} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor="microsoft-account-client"
                                value="Client ID"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <TextInput
                                id="microsoft-account-client"
                                value={data.client_id}
                                className="h-11 w-full border-border bg-background text-foreground"
                                onChange={(event) =>
                                    setData('client_id', event.target.value)
                                }
                            />
                            <InputError message={errors.client_id} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor="microsoft-account-secret-id"
                                value="Secret ID"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <TextInput
                                id="microsoft-account-secret-id"
                                value={data.client_secret_id}
                                className="h-11 w-full border-border bg-background text-foreground"
                                onChange={(event) =>
                                    setData(
                                        'client_secret_id',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={errors.client_secret_id} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor="microsoft-account-secret"
                                value="Secret value"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <div className="relative">
                                <TextInput
                                    id="microsoft-account-secret"
                                    type={showSecret ? 'text' : 'password'}
                                    value={data.client_secret}
                                    autoComplete="new-password"
                                    placeholder={
                                        account?.secret_saved
                                            ? 'Leave blank to keep the saved secret'
                                            : 'Enter the Microsoft secret value'
                                    }
                                    className="h-11 w-full border-border bg-background pe-11 text-foreground"
                                    onChange={(event) =>
                                        setData(
                                            'client_secret',
                                            event.target.value,
                                        )
                                    }
                                />
                                <button
                                    type="button"
                                    onClick={() =>
                                        setShowSecret((current) => !current)
                                    }
                                    className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                                    aria-label={
                                        showSecret
                                            ? 'Hide secret value'
                                            : 'Show secret value'
                                    }
                                    aria-pressed={showSecret}
                                >
                                    {showSecret ? (
                                        <EyeOffIcon className="size-4" />
                                    ) : (
                                        <EyeIcon className="size-4" />
                                    )}
                                </button>
                            </div>
                            <InputError message={errors.client_secret} />
                            {account?.secret_saved ? (
                                <label className="flex items-center gap-2 text-sm text-foreground">
                                    <input
                                        type="checkbox"
                                        checked={data.remove_client_secret}
                                        onChange={(event) =>
                                            setData(
                                                'remove_client_secret',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Remove the saved secret
                                </label>
                            ) : null}
                        </div>
                    </section>
                </CardContent>
            </Card>

            <FormActionFab
                cancelHref={route('admin.microsoft-accounts.index')}
                saveLabel={account ? 'Save account' : 'Create account'}
                disabled={processing}
            />
        </form>
    );
}
