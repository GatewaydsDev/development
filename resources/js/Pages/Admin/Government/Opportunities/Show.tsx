import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ArrowLeftIcon, ExternalLinkIcon } from 'lucide-react';
import type { OpportunityDetail, OpportunityQuota } from './types';

type ShowProps = {
    opportunity: OpportunityDetail;
    quota: OpportunityQuota;
};

const formatWhen = (value?: string | null) => {
    if (!value) {
        return 'Not listed';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
};

const listed = (value?: string | null) => value || 'Not listed';

export default function Show({ opportunity, quota }: ShowProps) {
    const agencyLevels = (opportunity.agency ?? '')
        .split('.')
        .map((part) => part.trim())
        .filter(Boolean);
    const office = [opportunity.office.city, opportunity.office.state, opportunity.office.zip]
        .filter(Boolean)
        .join(', ');

    return (
        <AuthenticatedLayout
            header={
                <div className="flex min-w-0 flex-col gap-3">
                    <Button asChild variant="outline" className="h-11 w-full sm:w-fit">
                        <Link href={route('admin.sam-gov.opportunities.index')}>
                            <ArrowLeftIcon className="size-4" />
                            Opportunities
                        </Link>
                    </Button>
                    <div>
                    <nav className="flex flex-wrap items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Government</span>
                        <span>/</span>
                        <span className="text-foreground">Opportunity</span>
                    </nav>
                    <div className="mt-1 flex flex-wrap items-center gap-2">
                        <h2 className="min-w-0 text-lg font-semibold leading-tight wrap-break-word text-emerald-700 sm:text-xl dark:text-emerald-300">
                            {opportunity.title}
                        </h2>
                            <Badge variant={opportunity.status === 'Open' ? 'success' : opportunity.status === 'Closed' ? 'secondary' : 'outline'}>
                                {opportunity.status}
                            </Badge>
                        </div>
                    </div>
                </div>
            }
        >
            <Head title={opportunity.title} />

            <div className="min-w-0 py-6 sm:py-8">
                <div className="grid w-full min-w-0 grid-cols-1 gap-6 px-4 sm:px-6 xl:grid-cols-2 xl:px-8">
                    <Card className="min-w-0 xl:col-span-2">
                        <CardHeader>
                            <CardTitle>Scope of work</CardTitle>
                            <CardDescription>
                                The description SAM.gov published for this notice. Attached files stay in Resource links.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {opportunity.scope_of_work ? (
                                <div
                                    className="max-w-full overflow-x-auto text-sm leading-6 wrap-break-word text-foreground [&_a]:break-all [&_a]:text-emerald-700 [&_a]:underline dark:[&_a]:text-emerald-300 [&_li]:ms-5 [&_ol]:mb-3 [&_ol]:list-decimal [&_p]:mb-3 [&_table]:w-full [&_ul]:mb-3 [&_ul]:list-disc"
                                    dangerouslySetInnerHTML={{ __html: opportunity.scope_of_work }}
                                />
                            ) : (
                                <div className="flex flex-col items-start gap-3">
                                    <p className="text-sm text-muted-foreground">
                                        {opportunity.scope_of_work === ''
                                            ? 'SAM.gov did not publish a scope of work for this notice.'
                                            : 'The scope of work stays unloaded until you ask for it. Loading it uses one SAM.gov request.'}
                                    </p>
                                    {opportunity.scope_error ? (
                                        <p className="text-sm text-destructive">{opportunity.scope_error}</p>
                                    ) : null}
                                    {opportunity.scope_of_work === null && (
                                        <Button
                                            type="button"
                                            className="h-11"
                                            disabled={quota.exhausted}
                                            onClick={() => router.post(route('admin.sam-gov.opportunities.description', opportunity.id), {}, { preserveScroll: true })}
                                        >
                                            Load scope of work
                                        </Button>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <DetailCard title="Opportunity" description="The notice saved from SAM.gov.">
                        <Fact label="Title" value={opportunity.title} />
                        <Fact label="Notice ID" value={opportunity.notice_id} />
                        <Fact label="Type" value={listed(opportunity.type)} />
                        <Fact label="Original type" value={listed(opportunity.base_type)} />
                        <Fact label="Classification" value={listed(opportunity.classification_code)} />
                        <Fact label="Posted" value={formatWhen(opportunity.posted_date)} />
                        <Fact label="Archive date" value={formatWhen(opportunity.archive_date)} />
                        <Fact label="Last synced" value={formatWhen(opportunity.last_synced_at)} />
                    </DetailCard>

                    <DetailCard title="Agency" description="Organization path published with the notice.">
                        {agencyLevels.length === 0 ? (
                            <Fact label="Organization" value="Not listed" />
                        ) : (
                            agencyLevels.map((level, index) => (
                                <Fact key={`${level}-${index}`} label={`Level ${index + 1}`} value={level} />
                            ))
                        )}
                        <Fact label="Office" value={office || 'Not listed'} />
                    </DetailCard>

                    <DetailCard title="Solicitation and deadline">
                        <Fact label="Solicitation number" value={listed(opportunity.solicitation_number)} />
                        <Fact label="Response deadline" value={formatWhen(opportunity.response_deadline)} />
                    </DetailCard>

                    <DetailCard title="Place of performance">
                        <Fact label="Address" value={opportunity.address} />
                        <Fact label="Street" value={listed(opportunity.place_of_performance_street)} />
                        <Fact label="Street line 2" value={listed(opportunity.place_of_performance_street2)} />
                        <Fact label="City" value={listed(opportunity.place_of_performance_city)} />
                        <Fact label="State" value={listed(opportunity.place_of_performance_state)} />
                        <Fact label="ZIP" value={listed(opportunity.place_of_performance_zip)} />
                    </DetailCard>

                    <DetailCard title="Classification">
                        <Fact label="NAICS code" value={listed(opportunity.naics_code)} />
                        <Fact label="Set-aside" value={listed(opportunity.set_aside)} />
                    </DetailCard>

                    <DetailCard title="Resource links" description={`${opportunity.document_count} document${opportunity.document_count === 1 ? '' : 's'} published with this notice.`}>
                        {opportunity.resource_links.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No attachment links were published.</p>
                        ) : (
                            <ul className="min-w-0 space-y-2 sm:col-span-2">
                                {opportunity.resource_links.map((link) => (
                                    <li key={link} className="min-w-0">
                                        <a
                                            href={link}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="block text-sm font-medium break-all text-emerald-700 underline-offset-4 hover:underline dark:text-emerald-300"
                                        >
                                            {link}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {opportunity.ui_link && (
                            <div className="sm:col-span-2">
                                <a
                                    href={opportunity.ui_link}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex h-12 w-full items-center justify-center gap-2.5 rounded-lg bg-[#12315a] px-4 text-sm font-semibold text-white shadow-sm ring-1 ring-black/10 transition hover:-translate-y-px hover:bg-[#0c2748] hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 sm:w-auto dark:ring-white/15"
                                >
                                    <span className="flex size-6 items-center justify-center rounded-md bg-sky-400 text-[#08203d]">
                                        <ExternalLinkIcon className="size-3.5" />
                                    </span>
                                    Open on SAM.gov
                                </a>
                            </div>
                        )}
                    </DetailCard>

                    <Card className="min-w-0 xl:col-span-2">
                        <CardHeader>
                            <CardTitle>Original API data</CardTitle>
                            <CardDescription>The SAM.gov opportunity record stored at the last sync.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {opportunity.raw_data ? (
                                <pre className="max-h-[32rem] max-w-full overflow-auto rounded-lg bg-muted p-4 text-xs leading-relaxed break-all whitespace-pre-wrap text-foreground">
                                    {JSON.stringify(opportunity.raw_data, null, 2)}
                                </pre>
                            ) : (
                                <p className="text-sm text-muted-foreground">No original record was stored.</p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

function DetailCard({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                {description && <CardDescription>{description}</CardDescription>}
            </CardHeader>
            <CardContent>
                <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">{children}</dl>
            </CardContent>
        </Card>
    );
}

function Fact({ label, value }: { label: string; value: string }) {
    return (
        <div className="min-w-0">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 font-medium wrap-break-word">{value}</dd>
        </div>
    );
}
