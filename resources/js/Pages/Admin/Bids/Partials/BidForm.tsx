import { FormAddButton, FormSectionHeading, formRemoveButtonClassName } from '@/Components/ContactDirectory/FormSection';
import CreatableSelect from '@/Components/CreatableSelect';
import QuickProjectDialog from '@/Components/QuickProjectDialog';
import Checkbox from '@/Components/Checkbox';
import FormActionFab from '@/Components/FormActionFab';
import ProjectPricePicker from '@/Components/ProjectPricePicker';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { flushPendingTextAutoSaves } from '@/Components/TextAutoSave';
import { saveDocumentDraft } from '@/lib/saveDocumentDraft';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
} from '@/Components/ui/card';
import { cn } from '@/lib/utils';
import { zodResolver } from '@hookform/resolvers/zod';
import { router, usePage } from '@inertiajs/react';
import { DraftingCompassIcon, FileUpIcon, FolderKanbanIcon, GitBranchIcon, ListOrderedIcon, PlusIcon, Trash2Icon } from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useRef, useState } from 'react';
import {
    FieldErrors,
    FieldPath,
    PathValue,
    useFieldArray,
    useForm,
    useWatch,
} from 'react-hook-form';
import { inputToDecimal } from '@/lib/money';
import { toast } from 'sonner';
import { z } from 'zod';
import { type PageProps } from '@/types';
import BidApplicationTextSection from './BidApplicationTextSection';
import {
    bidToFormData,
    blankRevision,
    blankScope,
    blankStage,
    scopeExtendedAmount,
    combinedPriceAmount,
    pricingFromQuotation,
    quotationImportHtml,
    scopesFromProject,
    type BidFormData,
    type BidOptions,
    type BidPayload,
    type BidProjectOption,
    type BidQuotationOption,
} from '../types';

const BID_SECTIONS = [
    { id: 'bid-details', label: 'Project', icon: FolderKanbanIcon, solid: 'border-emerald-700 bg-emerald-600 hover:bg-emerald-700', soft: 'border-emerald-300 bg-emerald-50 text-emerald-950 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200 dark:hover:bg-emerald-900/60' },
    { id: 'bid-revisions', label: 'Revisions', icon: GitBranchIcon, solid: 'border-violet-700 bg-violet-600 hover:bg-violet-700', soft: 'border-violet-300 bg-violet-50 text-violet-950 hover:bg-violet-100 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-200 dark:hover:bg-violet-900/60' },
    { id: 'bid-stages', label: 'Stages', icon: ListOrderedIcon, solid: 'border-blue-700 bg-blue-600 hover:bg-blue-700', soft: 'border-blue-300 bg-blue-50 text-blue-950 hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-200 dark:hover:bg-blue-900/60' },
    { id: 'bid-document', label: 'Bid page', icon: DraftingCompassIcon, solid: 'border-sky-800 bg-sky-700 hover:bg-sky-800', soft: 'border-sky-300 bg-sky-50 text-sky-950 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-200 dark:hover:bg-sky-900/60' },
] as const;

type BidFormProps = {
    action: string;
    method?: 'post' | 'patch';
    title: string;
    description: string;
    options: BidOptions;
    bid?: BidPayload;
    importQuotationUuid?: string | null;
    onSelectedProjectNameChange?: (name: string) => void;
};

const optionalDateSchema = z
    .string()
    .refine(
        (value) => value === '' || !Number.isNaN(Date.parse(value)),
        'Enter a valid date.',
    );

const optionalMoneySchema = z
    .string()
    .refine(
        (value) => value === '' || Number(value) >= 0,
        'Amount must be zero or greater.',
    );

const schema = z.object({
    project_id: z.string().trim().min(1, 'Select a project.'),
    project_price_ids: z.array(z.string()),
    assigned_to: z.string(),
    quotation_id: z.string(),
    notes: z
        .string()
        .max(250000, 'Bid information must be 250,000 characters or less.'),
    bid_shipping_text_template_id: z.string(),
    bid_scope_text_template_id: z.string(),
    print_layout_id: z.string(),
    print_layout_version: z.string(),
    layout_elements: z.object({
        elements: z.array(z.any()).max(1000),
        header_height: z.number().min(60).max(4000).optional(),
        header_background: z.string().max(32).optional(),
        text_case: z.string().max(20).optional(),
    }),
    include_signature: z.boolean(),
    scope_of_work_text: z
        .string()
        .max(250000, 'Scope of work text must be 250,000 characters or less.'),
    revisions: z.array(
        z.object({
            id: z.string(),
            number: z.string().trim().max(50),
            revision_date: optionalDateSchema,
            notes: z
                .string()
                .trim()
                .max(2000, 'Revision notes must be 2,000 characters or less.'),
            user_id: z.string(),
            user_name: z.string(),
        }),
    ),
    stages: z.array(
        z.object({
            stage_type_id: z.string(),
            stage_date: optionalDateSchema,
            notes: z.string().trim().max(2000),
        }),
    ),
    scopes: z.array(
        z.object({
            title_id: z.string(),
            scope_type: z.string(),
            title_name: z.string(),
            notations: z
                .string()
                .max(250000, 'Scope information must be 250,000 characters or less.'),
            products: z.array(
                z.object({
                    product_id: z.string(),
                    service_id: z.string(),
                    location: z
                        .string()
                        .trim()
                        .max(255, 'Location must be 255 characters or less.'),
                    description: z
                        .string()
                        .trim()
                        .max(
                            2000,
                            'Product description must be 2,000 characters or less.',
                        ),
                    quantity: optionalMoneySchema,
                    unit_bid: optionalMoneySchema,
                    extended: optionalMoneySchema,
                    allocated_handling: optionalMoneySchema,
                    combined_price: optionalMoneySchema,
                }),
            ),
        }),
    ),
    pricings: z.array(
        z.object({
            name: z.string(),
            revision_date: optionalDateSchema,
            notes: z.string().max(2000),
            items: z.array(
                z.object({
                    description: z.string(),
                    pricing_basis: z.string(),
                    status_id: z.string(),
                    amount: optionalMoneySchema,
                }),
            ),
        }),
    ),
}).superRefine((values, context) => {
    values.scopes.forEach((scope, scopeIndex) => {
        scope.products.forEach((product, productIndex) => {
            const hasValues =
                product.location.trim() !== '' ||
                product.quantity.trim() !== '' ||
                product.unit_bid.trim() !== '' ||
                product.allocated_handling.trim() !== '' ||
                product.combined_price.trim() !== '';

            if (product.description.trim() === '' && hasValues) {
                context.addIssue({
                    code: 'custom',
                    path: [
                        'scopes',
                        scopeIndex,
                        'products',
                        productIndex,
                        'description',
                    ],
                    message: 'Enter a product description.',
                });
            }
        });
    });

    const seenRevisions = new Map<string, number>();
    values.revisions.forEach((revision, index) => {
        const number = revision.number.trim().toLowerCase();

        if (number === '') {
            return;
        }

        const firstIndex = seenRevisions.get(number);

        if (firstIndex !== undefined) {
            context.addIssue({
                code: 'custom',
                path: ['revisions', index, 'number'],
                message: 'This revision is already added.',
            });
        } else {
            seenRevisions.set(number, index);
        }
    });
});

function errorMessage(
    errors: FieldErrors<BidFormData>,
    path: string,
): string | undefined {
    const parts = path.split('.');
    let current: unknown = errors;

    for (const part of parts) {
        if (!current || typeof current !== 'object') {
            return undefined;
        }

        current = (current as Record<string, unknown>)[part];
    }

    return typeof current === 'object' && current && 'message' in current
        ? String((current as { message?: string }).message)
        : undefined;
}

export default function BidForm({
    action,
    method = 'post',
    title,
    description,
    options,
    bid,
    importQuotationUuid = null,
    onSelectedProjectNameChange,
}: BidFormProps) {
    const { auth } = usePage<PageProps>().props;
    const [savedBid, setSavedBid] = useState<BidPayload | undefined>(bid);
    const currentUserId = auth.user?.id ? String(auth.user.id) : '';
    const defaultValues = useMemo(() => {
        const values = bidToFormData(bid);

        if (!bid && currentUserId) {
            const canAssign = (options.assignees ?? []).some(
                (assignee) => String(assignee.id) === currentUserId,
            );

            if (canAssign) {
                values.assigned_to = currentUserId;
            }
        }

        if (!values.scopes.length) {
            values.scopes = [blankScope()];
        }

        return values;
    }, [bid, currentUserId, options.assignees]);

    const {
        control,
        handleSubmit,
        setValue,
        setError,
        clearErrors,
        getValues,
        reset,
        formState: { errors: validationErrors, isSubmitting },
    } = useForm<BidFormData>({
        resolver: zodResolver(schema),
        defaultValues,
    });

    const {
        fields: revisionFields,
        append: appendRevision,
        remove: removeRevision,
        replace: replaceRevisions,
    } = useFieldArray({ control, name: 'revisions' });
    const {
        fields: stageFields,
        append: appendStage,
        remove: removeStage,
        replace: replaceStages,
    } = useFieldArray({ control, name: 'stages' });
    const {
        fields: scopeFields,
        remove: removeScope,
        replace: replaceScopes,
    } = useFieldArray({ control, name: 'scopes' });

    const [activeSection, setActiveSection] = useState('bid-details');
    const [pendingDelete, setPendingDelete] = useState<{
        type: 'revision' | 'stage' | 'scope';
        index: number;
        name?: string;
    } | null>(null);
    const [pendingImportQuotation, setPendingImportQuotation] =
        useState<BidQuotationOption | null>(null);
    const [projectDialogOpen, setProjectDialogOpen] = useState(false);
    const canCreateProjects = Boolean(auth.can?.createProjects);
    const canAddProjectPrice = Boolean(auth.can?.viewSensitiveProjectFields);

    const data = useWatch({
        control,
        defaultValue: defaultValues,
    }) as BidFormData;
    const savedBaseline = useRef(JSON.stringify(defaultValues));
    const hasUnsavedChanges = JSON.stringify(data) !== savedBaseline.current;
    const aiMissing = data.project_id?.trim() ? [] : ['Select a project.'];

    useEffect(() => {
        if (data.project_id?.trim() && validationErrors.project_id?.type === 'manual') {
            clearErrors('project_id');
        }
    }, [clearErrors, data.project_id, validationErrors.project_id]);

    const selectedProject = options.projects.find(
        (project) => String(project.id) === (data.project_id ?? ''),
    );

    useEffect(() => {
        onSelectedProjectNameChange?.(selectedProject?.name ?? '');
    }, [onSelectedProjectNameChange, selectedProject?.name]);

    useEffect(() => {
        if (scopeFields.length > 0) {
            return;
        }

        replaceScopes([blankScope()]);
    }, [replaceScopes, scopeFields.length]);

    const setData = <Field extends FieldPath<BidFormData>>(
        field: Field,
        value: PathValue<BidFormData, Field>,
    ) => {
        setValue(field, value, {
            shouldDirty: true,
            shouldValidate: true,
        });
    };

    const quotations = options.quotations ?? [];
    const [importQuotationValue, setImportQuotationValue] = useState(
        '',
    );
    const autoImported = useRef(false);

    const applyQuotation = (quotation: BidQuotationOption) => {
        if (!quotation.project_id) {
            toast.error(
                'Link this quotation to a project before importing it onto a bid.',
            );
            return false;
        }

        const current = getValues();
        const project = options.projects.find(
            (item) => item.id === quotation.project_id,
        );

        setData('quotation_id', String(quotation.id));
        setData('project_id', String(quotation.project_id));
        setData(
            'project_price_ids',
            (quotation.project_price_ids ?? [])
                .map((id) => String(id))
                .filter((id) =>
                    (project?.prices ?? []).some(
                        (price) => String(price.id) === id,
                    ),
                ),
        );
        replaceScopes(
            scopesFromProject(project, options.scopeTitles, options.products),
        );
        setData('scope_of_work_text', quotationImportHtml(quotation));
        setData('pricings', [pricingFromQuotation(quotation)]);

        if (current.notes.trim() === '' && quotation.notes) {
            setData(
                'notes',
                `<p>${quotation.notes
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/\n/g, '<br />')}</p>`,
            );
        }

        toast.success(
            `Imported ${quotation.quotation_number}. The quotation stays saved and linked to this bid.`,
        );

        return true;
    };

    const handleImportQuotationClick = () => {
        const quotation = quotations.find(
            (item) => String(item.id) === importQuotationValue,
        );

        if (!quotation) {
            toast.error('Select a quotation to import.');
            return;
        }

        if (!quotation.project_id) {
            toast.error(
                'Link this quotation to a project before importing it onto a bid.',
            );
            return;
        }

        const current = getValues();
        const replacingProject =
            current.project_id !== '' &&
            current.project_id !== String(quotation.project_id);

        if (replacingProject || current.scope_of_work_text.trim() !== '') {
            setPendingImportQuotation(quotation);
            return;
        }

        applyQuotation(quotation);
    };

    useEffect(() => {
        if (autoImported.current || !importQuotationUuid) {
            return;
        }

        const quotation = quotations.find((item) => item.uuid === importQuotationUuid);

        if (!quotation) {
            return;
        }

        autoImported.current = true;
        setImportQuotationValue(String(quotation.id));
        applyQuotation(quotation);
    }, [importQuotationUuid, quotations]);

    const bidPayload = (values: BidFormData) => ({
                ...values,
                assigned_to: values.assigned_to.trim() || null,
                quotation_id: values.quotation_id.trim() || null,
                project_price_ids: values.project_price_ids,
                bid_shipping_text_template_id:
                    values.bid_shipping_text_template_id.trim() || null,
                bid_scope_text_template_id:
                    values.bid_scope_text_template_id.trim() || null,
                scope_of_work_text: values.scope_of_work_text,
                print_layout_id: values.print_layout_id.trim() || null,
                print_layout_version: values.print_layout_version || null,
                stages: values.stages.filter(
                    (stage) => stage.stage_type_id.trim() !== '',
                ),
                revisions: (values.revisions ?? [])
                    .filter((revision) => revision.number.trim() !== '')
                    .map((revision) => ({
                        id: revision.id.trim() || null,
                        number: revision.number,
                        revision_date: revision.revision_date,
                        notes: revision.notes,
                    })),
                scopes: values.scopes
                    .filter(
                        (scope) =>
                            scope.title_id.trim() !== '' ||
                            scope.scope_type.trim() !== '',
                    )
                    .map((scope) => ({
                        ...scope,
                        notations: '',
                        products: scope.products
                            .filter(
                                (product) =>
                                    product.description.trim() !== '' ||
                                    product.location.trim() !== '' ||
                                    product.quantity.trim() !== '' ||
                                product.unit_bid.trim() !== '' ||
                                product.allocated_handling.trim() !== '' ||
                                product.combined_price.trim() !== '',
                            )
                            .map((product) => ({
                                ...product,
                                product_id: product.product_id.trim() || null,
                                service_id: product.service_id.trim() || null,
                                location: product.location.trim() || null,
                                description: product.description.trim() || null,
                                quantity: inputToDecimal(product.quantity) || null,
                                unit_bid: inputToDecimal(product.unit_bid) || null,
                                extended:
                                    inputToDecimal(
                                        scopeExtendedAmount(
                                            product.quantity,
                                            product.unit_bid,
                                            product.allocated_handling,
                                            combinedPriceAmount(
                                                product.unit_bid,
                                                product.allocated_handling,
                                            ),
                                        ),
                                    ) || null,
                                allocated_handling:
                                    inputToDecimal(product.allocated_handling) ||
                                    null,
                                combined_price:
                                    inputToDecimal(
                                        combinedPriceAmount(
                                            product.unit_bid,
                                            product.allocated_handling,
                                        ),
                                    ) || null,
                            })),
                    })),
                pricings: values.pricings
                    .map((pricing) => ({
                        ...pricing,
                        items: pricing.items.filter(
                            (item) =>
                                item.description.trim() !== '' ||
                                item.pricing_basis.trim() !== '' ||
                                String(item.amount ?? '').trim() !== '',
                        ),
                    }))
                    .filter(
                        (pricing) =>
                            pricing.items.length > 0 ||
                            pricing.notes.trim() !== '' ||
                            pricing.revision_date.trim() !== '',
                    ),
            });

    const visibleBidPayload = (values: BidFormData) => {
        const payload = bidPayload(values);

        if (!options.can.viewStages) {
            delete payload.stages;
        }

        if (!options.can.viewRevisions) {
            delete payload.revisions;
        }

        if (!options.can.viewPage) {
            delete payload.notes;
            delete payload.bid_shipping_text_template_id;
            delete payload.print_layout_id;
            delete payload.print_layout_version;
            delete payload.layout_elements;
        }

        return payload;
    };

    const applyServerErrors = (serverErrors: Record<string, string>) => {
        Object.entries(serverErrors).forEach(([field, message]) => {
            setError(field as FieldPath<BidFormData>, { type: 'server', message });
        });
    };
    const saveCurrent = () => new Promise<boolean>((resolve) => {
        void handleSubmit(async () => {
            try {
                if (!(await flushPendingTextAutoSaves())) throw new Error('The current bid text could not be saved. Try again before updating the layout.');
                const values = getValues();
                const result = await saveDocumentDraft<BidPayload>(
                    savedBid ? route('admin.bids.update', savedBid.uuid) : action,
                    savedBid ? 'patch' : method, visibleBidPayload(values), applyServerErrors,
                );
                setSavedBid(result);
                const savedValues = {
                    ...values,
                    ...(options.can.viewRevisions
                        ? { revisions: bidToFormData(result).revisions }
                        : {}),
                };
                savedBaseline.current = JSON.stringify(savedValues);
                reset(savedValues);
                toast.success('Current bid changes saved. The new layout will remain a draft until you save again.');
                resolve(true);
            } catch (error) {
                toast.error(error instanceof Error ? error.message : 'The bid could not be saved. Your edits are unchanged.');
                resolve(false);
            }
        }, () => {
            toast.error('Check the highlighted bid fields before saving and updating the layout.');
            resolve(false);
        })();
    });
    const submit = handleSubmit(
        async (values) => {
            if (!(await flushPendingTextAutoSaves())) {
                toast.error('The current bid text could not be saved. Try again before saving the bid.');
                return;
            }
            const payload = visibleBidPayload(values);

            const submitOptions = {
                onError: (serverErrors: Record<string, string>) => {
                    Object.entries(serverErrors).forEach(([field, message]) => {
                        setError(field as FieldPath<BidFormData>, {
                            type: 'server',
                            message: String(message),
                        });
                    });
                    toast.error(
                        Object.values(serverErrors)[0] ||
                            'The bid could not be saved. Check the form and try again.',
                    );
                },
            };

            if (savedBid) {
                router.patch(route('admin.bids.update', savedBid.uuid), payload, submitOptions);
                return;
            }

            router.post(action, payload, submitOptions);
        },
        () => {
            toast.error(
                'The bid could not be saved. Check the highlighted fields and try again.',
            );
        },
    ) as FormEventHandler;

    const inputClassName =
        'h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring';
    const extraFieldValues = useMemo(() => {
        const assignee = (options.assignees ?? []).find(
            (item) => String(item.id) === (data.assigned_to ?? ''),
        );
        const quotation = quotations.find(
            (item) => String(item.id) === (data.quotation_id ?? ''),
        );

        return {
            bid_date: data.stages[data.stages.length - 1]?.stage_date
                || savedBid?.created_at || new Date().toLocaleDateString('en-CA'),
            authorized_representative: assignee?.name ?? '',
            ...quotation?.field_values,
            quotation_number: quotation?.quotation_number ?? '',
            quotation_title: quotation?.title ?? '',
        };
    }, [
        options.assignees,
        quotations,
        data.assigned_to,
        data.quotation_id,
        data.stages,
        savedBid?.created_at,
    ]);

    useEffect(() => {
        const nodes = BID_SECTIONS.map((section) =>
            document.getElementById(section.id),
        ).filter((node): node is HTMLElement => node !== null);

        if (nodes.length === 0) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];

                if (visible?.target.id) {
                    setActiveSection(visible.target.id);
                }
            },
            { rootMargin: '-25% 0px -55% 0px', threshold: [0.1, 0.25, 0.5] },
        );

        nodes.forEach((node) => {
            if (node) {
                observer.observe(node);
            }
        });

        return () => observer.disconnect();
    }, []);

    return (
        <form onSubmit={submit} className="flex w-full min-w-0 max-w-full flex-col gap-4 pb-28 sm:gap-6 lg:pr-20 lg:pb-6">
            <div data-section-stack className="z-30 bg-background pb-2 md:sticky md:top-[4.75rem] lg:top-[7.25rem]">
            <nav
                aria-label="Bid sections"
                className="flex gap-1 overflow-x-auto rounded-xl border border-[#c5d0dc] bg-[#eef3f8] p-1.5 text-[#0a2540] shadow-sm dark:border-[#353a42] dark:bg-[#212429] dark:text-[#e6e8eb]"
            >
                {BID_SECTIONS.filter((section) => {
                    if (section.id === 'bid-revisions') {
                        return options.can.viewRevisions;
                    }

                    if (section.id === 'bid-stages') {
                        return options.can.viewStages;
                    }

                    if (section.id === 'bid-document') {
                        return options.can.viewPage;
                    }

                    return true;
                }).map((section) => {
                    const active = activeSection === section.id;

                    return (
                    <a
                        key={section.id}
                        href={`#${section.id}`}
                        aria-current={active ? 'location' : undefined}
                        className={cn(
                            'inline-flex shrink-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition',
                            active ? `${section.solid} text-white hover:text-white` : section.soft,
                        )}
                        onClick={(event) => {
                            event.preventDefault();
                            setActiveSection(section.id);
                            document.getElementById(section.id)?.scrollIntoView({
                                behavior: 'smooth',
                                block: 'start',
                            });
                        }}
                    >
                        <section.icon className="size-4" />
                        {section.label}
                    </a>
                    );
                })}
            </nav>
            </div>

            <Card id="bid-details" className="scroll-mt-48 overflow-visible border-sky-200 bg-sky-50/70 shadow-sm max-sm:rounded-none max-sm:border-x-0 dark:border-sky-900 dark:bg-sky-950/30">
                <CardHeader className="p-3 sm:p-6">
                    <FormSectionHeading icon={FolderKanbanIcon} title={title} description={description} />
                </CardHeader>
                <CardContent className="flex flex-col gap-4 p-3 pt-0 sm:gap-6 sm:p-6 sm:pt-0">
                    <div className="flex flex-col gap-5">
                        <div className="grid gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                            <div className="flex min-w-0 flex-col gap-2">
                                <CreatableSelect
                                    id="bid-project"
                                    label="Project name"
                                    labelAction={
                                        canCreateProjects ? (
                                            <Button
                                                type="button"
                                                variant="create"
                                                className="h-8 w-auto shrink-0 px-3 text-xs"
                                                onClick={() =>
                                                    setProjectDialogOpen(true)
                                                }
                                            >
                                                <PlusIcon className="size-3.5" />
                                                New project
                                            </Button>
                                        ) : null
                                    }
                                    value={data.project_id ?? ''}
                                    options={options.projects}
                                    allowCreate={false}
                                    placeholder="Type to find a project"
                                    error={errorMessage(validationErrors, 'project_id')}
                                    onChange={(projectId) => {
                                        const previousProjectId = data.project_id;
                                        setData('project_id', projectId);
                                        setData('project_price_ids', []);

                                        if (projectId === previousProjectId) {
                                            return;
                                        }

                                        const project = options.projects.find(
                                            (item) => String(item.id) === projectId,
                                        );

                                        replaceScopes(
                                            scopesFromProject(
                                                project,
                                                options.scopeTitles,
                                                options.products,
                                                options.services,
                                            ),
                                        );

                                        const linkedQuotation = quotations.find(
                                            (item) =>
                                                String(item.id) ===
                                                (data.quotation_id ?? ''),
                                        );

                                        if (
                                            linkedQuotation?.project_id &&
                                            String(linkedQuotation.project_id) !==
                                                projectId
                                        ) {
                                            setData('quotation_id', '');
                                        }
                                    }}
                                />
                            </div>
                            <div className="flex flex-col gap-2">
                                <InputLabel
                                    htmlFor="bid-assigned-to"
                                    value="Assigned to / Authorized representative"
                                    className="text-emerald-700 dark:text-emerald-300"
                                />
                                <select
                                    id="bid-assigned-to"
                                    value={data.assigned_to ?? ''}
                                    onChange={(event) =>
                                        setData(
                                            'assigned_to',
                                            event.target.value,
                                        )
                                    }
                                    className={`${inputClassName} rounded-md border px-3 text-sm shadow-sm focus:outline-none focus:ring-2`}
                                >
                                    <option value="">Unassigned</option>
                                    {(options.assignees ?? []).map(
                                        (assignee) => (
                                            <option
                                                key={assignee.id}
                                                value={assignee.id}
                                            >
                                                {assignee.name}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <p className="text-xs text-muted-foreground">
                                    This name appears on the printed bid
                                    signature.
                                </p>
                                <InputError
                                    message={errorMessage(
                                        validationErrors,
                                        'assigned_to',
                                    )}
                                />
                            </div>
                        </div>
                        <div className="flex flex-col gap-2">
                            <label htmlFor="bid-include-signature" className="flex items-center gap-2 text-sm font-medium">
                                <Checkbox
                                    id="bid-include-signature"
                                    checked={data.include_signature ?? true}
                                    onChange={(event) => setData('include_signature', event.target.checked)}
                                    aria-describedby="bid-include-signature-help"
                                    aria-invalid={Boolean(errorMessage(validationErrors, 'include_signature'))}
                                />
                                Include signature section
                            </label>
                            <p id="bid-include-signature-help" className="text-xs text-muted-foreground">
                                Include the authorization and signature fields in the printed bid, PDF, and Word document.
                            </p>
                            <InputError message={errorMessage(validationErrors, 'include_signature')} />
                        </div>
                        {selectedProject ? (
                            <p className="text-sm text-muted-foreground">
                                Contractor:{' '}
                                {selectedProject.contractor_name ||
                                    'Not assigned on this project'}
                            </p>
                        ) : null}
                        {selectedProject ? (
                            <div className="flex flex-col gap-3">
                                <div>
                                    <h3 className="text-sm font-semibold text-foreground">
                                        Project price
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        Check every price from this project that
                                        belongs on the bid, such as 2 windows
                                        and 3 windows.
                                    </p>
                                </div>
                                <ProjectPricePicker
                                    prices={selectedProject.prices ?? []}
                                    value={data.project_price_ids ?? []}
                                    onChange={(ids) =>
                                        setData('project_price_ids', ids)
                                    }
                                />
                                <InputError
                                    message={errorMessage(
                                        validationErrors,
                                        'project_price_ids',
                                    )}
                                />
                            </div>
                        ) : null}
                        {quotations.length > 0 ? (
                            <div className="grid min-w-0 w-full gap-5 lg:grid-cols-[minmax(0,1.4fr)_auto] lg:items-end">
                                <CreatableSelect
                                    id="bid-import-quotation"
                                    label="Import quotation"
                                    value={importQuotationValue}
                                    options={quotations}
                                    allowCreate={false}
                                    placeholder="Type to find a saved quotation"
                                    hint="The quotation stays in Quotations. Import copies the project and line items onto this bid."
                                    wrapOptions
                                    onChange={(quotationId) =>
                                        setImportQuotationValue(quotationId)
                                    }
                                />
                                <Button
                                    type="button"
                                    className="h-11 w-full bg-emerald-600 text-white hover:bg-emerald-700 lg:w-auto"
                                    onClick={handleImportQuotationClick}
                                >
                                    <FileUpIcon className="size-4" />
                                    Import quotation
                                </Button>
                            </div>
                        ) : null}
                        {data.quotation_id ? (
                            <p className="text-sm text-muted-foreground">
                                Linked to quotation{' '}
                                {quotations.find(
                                    (item) =>
                                        String(item.id) === data.quotation_id,
                                )?.quotation_number ??
                                    bid?.quotation?.quotation_number ??
                                    `#${data.quotation_id}`}
                                . The original quote remains saved.
                            </p>
                        ) : null}
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor="bid-project-address"
                                value="Project address"
                                className="text-emerald-700 dark:text-emerald-300"
                            />
                            <TextInput
                                id="bid-project-address"
                                value={selectedProject?.site_address ?? ''}
                                disabled
                                readOnly
                                className="h-11 w-full cursor-not-allowed border-border bg-muted text-foreground"
                                placeholder="Select a project to see the address"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            {options.can.viewRevisions && (
            <section id="bid-revisions" data-add-scope className="scroll-mt-48 flex flex-col gap-4 rounded-xl border border-violet-200 bg-violet-50/70 p-3 dark:border-violet-900 dark:bg-violet-950/30 sm:p-5">
                <FormSectionHeading
                    icon={GitBranchIcon}
                    title="Bid revisions"
                    description="Track drawing or document revisions for this bid."
                />

                {revisionFields.length > 0 && (
                    <div data-add-list className="flex flex-col gap-4">
                        {revisionFields.map((field, index) => {
                            const revision = data.revisions?.[index];

                            return (
                                <div
                                    key={field.id}
                                    data-add-row
                                    className="grid min-w-0 gap-4 overflow-visible rounded-lg border border-emerald-200 bg-background p-4 dark:border-emerald-900/70 xl:grid-cols-[minmax(0,0.7fr)_minmax(0,0.9fr)_minmax(0,1.1fr)_minmax(0,1.3fr)_auto]"
                                >
                                    <div className="flex flex-col gap-2">
                                        <InputLabel
                                            htmlFor={`bid-revision-number-${index}`}
                                            value="Revision"
                                            className="text-emerald-700 dark:text-emerald-300"
                                        />
                                        <TextInput
                                            id={`bid-revision-number-${index}`}
                                            value={revision?.number ?? ''}
                                            className={inputClassName}
                                            placeholder="A, B, 1"
                                            onChange={(event) =>
                                                setData(
                                                    `revisions.${index}.number`,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errorMessage(
                                                validationErrors,
                                                `revisions.${index}.number`,
                                            )}
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <InputLabel
                                            htmlFor={`bid-revision-date-${index}`}
                                            value="Date"
                                            className="text-emerald-700 dark:text-emerald-300"
                                        />
                                        <TextInput
                                            id={`bid-revision-date-${index}`}
                                            type="date"
                                            value={
                                                revision?.revision_date ?? ''
                                            }
                                            className={inputClassName}
                                            onChange={(event) =>
                                                setData(
                                                    `revisions.${index}.revision_date`,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <InputLabel
                                            htmlFor={`bid-revision-user-${index}`}
                                            value="Updated by"
                                            className="text-emerald-700 dark:text-emerald-300"
                                        />
                                        <TextInput
                                            id={`bid-revision-user-${index}`}
                                            value={revision?.user_name ?? ''}
                                            disabled
                                            readOnly
                                            className={`${inputClassName} cursor-not-allowed bg-muted`}
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <InputLabel
                                            htmlFor={`bid-revision-notes-${index}`}
                                            value="Notes"
                                            className="text-emerald-700 dark:text-emerald-300"
                                        />
                                        <TextInput
                                            id={`bid-revision-notes-${index}`}
                                            value={revision?.notes ?? ''}
                                            className={inputClassName}
                                            onChange={(event) =>
                                                setData(
                                                    `revisions.${index}.notes`,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="flex items-start lg:pt-7">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className={formRemoveButtonClassName}
                                            aria-label={`Remove revision ${index + 1}`}
                                            onClick={() =>
                                                setPendingDelete({
                                                    type: 'revision',
                                                    index,
                                                    name: revision?.number
                                                        ? `Revision ${revision.number}`
                                                        : undefined,
                                                })
                                            }
                                        >
                                            <Trash2Icon className="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
                <FormAddButton
                    onClick={() =>
                        appendRevision(
                            blankRevision(
                                currentUserId,
                                auth.user?.name ?? '',
                            ),
                        )
                    }
                >
                    Add revision
                </FormAddButton>
            </section>
            )}

            {options.can.viewStages && (
            <section id="bid-stages" data-add-scope className="scroll-mt-48 flex flex-col gap-4 rounded-xl border border-emerald-200 bg-emerald-50/70 p-3 dark:border-emerald-900 dark:bg-emerald-950/30 sm:p-5">
                <FormSectionHeading
                    icon={ListOrderedIcon}
                    title="Bid stages"
                    description="Track preliminary, revised, and later stages. Type a new stage name to create it."
                />

                <div data-add-list className="flex flex-col gap-4">
                    {stageFields.map((field, index) => {
                        const selectedIds = (data.stages ?? [])
                            .map((item, itemIndex) =>
                                itemIndex === index ? '' : item.stage_type_id,
                            )
                            .filter(Boolean);

                        return (
                            <div
                                key={field.id}
                                data-add-row
                                className="grid min-w-0 gap-4 overflow-visible rounded-lg border border-emerald-200 bg-background p-4 dark:border-emerald-900/70 xl:grid-cols-[minmax(0,1.3fr)_10rem_minmax(0,1fr)_auto]"
                            >
                                <CreatableSelect
                                    id={`bid-stage-${index}`}
                                    label="Stage"
                                    value={data.stages?.[index]?.stage_type_id ?? ''}
                                    options={options.stageTypes}
                                    disabledIds={selectedIds}
                                    createRoute={route(
                                        'admin.bid-stage-types.store',
                                    )}
                                    catalogKey="stageTypes"
                                    entityLabel="stage"
                                    placeholder="Preliminary Bid"
                                    error={errorMessage(
                                        validationErrors,
                                        `stages.${index}.stage_type_id`,
                                    )}
                                    onChange={(stageTypeId) =>
                                        setData(
                                            `stages.${index}.stage_type_id`,
                                            stageTypeId,
                                        )
                                    }
                                />
                                <div className="flex flex-col gap-2">
                                    <InputLabel
                                        htmlFor={`bid-stage-date-${index}`}
                                        value="Date"
                                        className="text-emerald-700 dark:text-emerald-300"
                                    />
                                    <TextInput
                                        id={`bid-stage-date-${index}`}
                                        type="date"
                                        value={
                                            data.stages?.[index]?.stage_date ??
                                            ''
                                        }
                                        className={inputClassName}
                                        onChange={(event) =>
                                            setData(
                                                `stages.${index}.stage_date`,
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="flex flex-col gap-2">
                                    <InputLabel
                                        htmlFor={`bid-stage-notes-${index}`}
                                        value="Notes"
                                        className="text-emerald-700 dark:text-emerald-300"
                                    />
                                    <TextInput
                                        id={`bid-stage-notes-${index}`}
                                        value={data.stages?.[index]?.notes ?? ''}
                                        className={inputClassName}
                                        placeholder="Optional"
                                        onChange={(event) =>
                                            setData(
                                                `stages.${index}.notes`,
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="flex items-start lg:pt-7">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className={formRemoveButtonClassName}
                                        aria-label={`Remove stage ${index + 1}`}
                                        onClick={() => {
                                            const stageName =
                                                options.stageTypes.find(
                                                    (type) =>
                                                        String(type.id) ===
                                                        data.stages?.[index]
                                                            ?.stage_type_id,
                                                )?.name;

                                            setPendingDelete({
                                                type: 'stage',
                                                index,
                                                name: stageName,
                                            });
                                        }}
                                    >
                                        <Trash2Icon className="size-4" />
                                    </Button>
                                </div>
                            </div>
                        );
                    })}
                </div>
                <FormAddButton onClick={() => appendStage(blankStage())}>
                    Add stage
                </FormAddButton>
            </section>
            )}

            {options.can.viewPage && (
            <section id="bid-document" className="scroll-mt-48">
            <BidApplicationTextSection
                purpose="shipping"
                options={options}
                project={selectedProject}
                scopes={data.scopes ?? []}
                extraFieldValues={extraFieldValues}
                showLayoutPicker
                design={data.layout_elements}
                aiFacts={{
                    project: selectedProject?.name ?? '',
                    project_number: selectedProject?.project_number ?? '',
                    contractor: selectedProject?.contractor_name ?? '',
                    site: selectedProject?.site_address ?? '',
                    scopes: (data.scopes ?? []).map((scope) => scope.title_name).filter(Boolean).join(', '),
                }}
                aiMissing={aiMissing}
                onAiBlocked={() => {
                    setError('project_id', { type: 'manual', message: 'Select a project.' });
                    document.getElementById('bid-project')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }}
                logoSrc={options.company?.logo_url || '/images/Gateway_Door_Systems_Logo.png'}
                onDesignChange={(design, html) => {
                    setData('layout_elements', design);
                    setData('notes', html);
                }}
                printLayoutId={data.print_layout_id ?? ''}
                onPrintLayoutIdChange={(id) => setData('print_layout_id', id)}
                printLayoutVersion={data.print_layout_version ?? ''}
                onPrintLayoutVersionChange={(version) => setData('print_layout_version', version)}
                hasUnsavedChanges={hasUnsavedChanges} onSaveCurrent={saveCurrent}
                value={data.notes ?? ''}
                templateId={data.bid_shipping_text_template_id ?? ''}
                error={errorMessage(validationErrors, 'notes')}
                onChange={(html) => setData('notes', html)}
                onTemplateIdChange={(id) =>
                    setData('bid_shipping_text_template_id', id)
                }
                autoSave={{
                    persistKey: savedBid ? `bid:${savedBid.id}` : null,
                    url: savedBid ? route('admin.bids.autosave', savedBid.uuid) : null,
                    field: 'notes',
                    extraData: {
                        print_layout_id: data.print_layout_id || null,
                        print_layout_version: data.print_layout_version || null,
                        layout_elements: data.layout_elements,
                    },
                    unavailableMessage:
                        'AutoSave on. Add the bid to start saving this text.',
                }}
            />
            </section>
            )}

            <FormActionFab
                cancelHref={route('admin.bids.index')}
                saveLabel={savedBid ? 'Save bid' : 'Add bid'}
                disabled={isSubmitting}
                printHref={
                    savedBid && options.can.viewPage
                        ? route('admin.bids.print', savedBid.uuid)
                        : undefined
                }
                printLabel={savedBid ? 'Print bid' : 'Print'}
                showPrint={true}
            />

            {/* Delete confirmation dialog */}
            <AlertDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDelete(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {pendingDelete?.type === 'revision'
                                ? 'Remove revision?'
                                : pendingDelete?.type === 'stage'
                                  ? 'Remove stage?'
                                  : pendingDelete?.type === 'scope'
                                    ? 'Remove scope?'
                                    : 'Remove item?'}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingDelete?.type === 'revision'
                                ? `Are you sure you want to remove ${pendingDelete.name ? pendingDelete.name : `revision ${pendingDelete.index + 1}`}? This action cannot be undone.`
                                : pendingDelete?.type === 'stage'
                                  ? `Are you sure you want to remove ${pendingDelete.name ? `the “${pendingDelete.name}” stage` : `stage ${pendingDelete.index + 1}`}? This action cannot be undone.`
                                  : pendingDelete?.type === 'scope'
                                    ? `Are you sure you want to remove ${pendingDelete.name ? `the “${pendingDelete.name}” scope` : `scope ${pendingDelete.index + 1}`}? All line items within this scope will also be removed.`
                                    : 'Are you sure you want to remove this item? This action cannot be undone.'}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={() => {
                                if (pendingDelete?.type === 'revision') {
                                    removeRevision(pendingDelete.index);
                                } else if (pendingDelete?.type === 'stage') {
                                    removeStage(pendingDelete.index);
                                } else if (pendingDelete?.type === 'scope') {
                                    removeScope(pendingDelete.index);
                                }
                                setPendingDelete(null);
                            }}
                        >
                            {pendingDelete?.type === 'revision'
                                ? 'Remove revision'
                                : pendingDelete?.type === 'stage'
                                  ? 'Remove stage'
                                  : pendingDelete?.type === 'scope'
                                    ? 'Remove scope'
                                    : 'Remove'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            {/* Import quotation confirmation */}
            <AlertDialog
                open={pendingImportQuotation !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingImportQuotation(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Import this quotation?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Import “{pendingImportQuotation?.quotation_number}” onto the bid form? The quotation stays saved. Project and quoted items on this form will be replaced.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">
                            Keep current bid
                        </AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            onClick={() => {
                                if (pendingImportQuotation) {
                                    applyQuotation(pendingImportQuotation);
                                    setPendingImportQuotation(null);
                                }
                            }}
                        >
                            Import quotation
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <QuickProjectDialog
                show={projectDialogOpen}
                showContractorName
                allowPrice={canAddProjectPrice}
                onClose={() => setProjectDialogOpen(false)}
                onCreated={(project) => {
                    const created = project as BidProjectOption;
                    const priceIds = (created.prices ?? []).map((price) =>
                        String(price.id),
                    );

                    setData('project_id', String(created.id));
                    setData('project_price_ids', priceIds);
                    replaceScopes(
                        scopesFromProject(
                            created,
                            options.scopeTitles,
                            options.products,
                            options.services,
                        ),
                    );
                }}
            />
        </form>
    );
}
