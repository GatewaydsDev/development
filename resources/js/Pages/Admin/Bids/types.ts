import type { PrintLayoutOption } from './layoutSections';
import { applyMarkup, parseDecimal } from '@/lib/money';

export type BidProjectScopeOption = {
    type: string;
    name: string;
    notes?: string | null;
    product_id?: number | null;
    service_id?: number | null;
};

export type BidProjectOption = {
    id: number;
    name: string;
    project_number?: string | null;
    contractor_name?: string | null;
    contractor_contact_name?: string | null;
    contractor_email?: string | null;
    contractor_phone?: string | null;
    contractor_address?: string | null;
    contractor_website?: string | null;
    site_address?: string | null;
    estimated_start_date?: string | null;
    estimated_end_date?: string | null;
    site_state?: string | null;
    prices?: Array<{
        id: number;
        label: string;
        amount: string | number;
    }>;
    scopes?: BidProjectScopeOption[];
};

export type BidTextTemplateOption = {
    id: number;
    uuid: string;
    name: string;
    body: string;
};

export type BidCompanyOption = {
    name: string;
    speciality?: string | null;
    legal_name?: string | null;
    email?: string | null;
    phone?: string | null;
    address?: string | null;
    contact_phone?: string | null;
    website?: string | null;
    contact_url?: string | null;
    logo_url?: string | null;
};

export type BidCatalogStatePrice = {
    tax_state_id: number;
    tax_state?: {
        id: number;
        name: string;
        rate?: number | null;
    } | null;
    price?: string | number | null;
    markup_percent?: string | number | null;
    sell_price?: string | number | null;
};

export type BidCatalogOption = {
    id: number;
    name: string;
    abbreviation?: string | null;
    description?: string | null;
    kind?: string | null;
    price?: string | number | null;
    markup_percent?: string | number | null;
    sell_price?: string | number | null;
    state_prices?: BidCatalogStatePrice[];
};

export type BidCapabilities = {
    create: boolean;
    update: boolean;
    delete: boolean;
    viewPage: boolean;
    viewStages: boolean;
    viewRevisions: boolean;
};

export type BidQuotationLineOption = {
    description: string;
    quantity?: string | number | null;
    size?: string | null;
    unit_price?: string | number | null;
    extended?: string | number | null;
};

export type BidQuotationOption = {
    field_values?: Record<string, string>;
    id: number;
    uuid: string;
    name: string;
    quotation_number: string;
    title: string;
    project_id?: number | null;
    project_price_ids?: number[];
    notes?: string | null;
    line_items: BidQuotationLineOption[];
};

export type BidTextFieldOption = {
    id: number;
    key: string;
    name: string;
    source?: string | null;
    value?: string | null;
};

export type PreBidOption = {
    id: number;
    uuid: string;
    name: string;
    project_id?: string | null;
    project_name?: string | null;
    assigned_to?: string | null;
    assignee_name?: string | null;
    notes?: string | null;
    bid_shipping_text_template_id?: string | null;
    bid_scope_text_template_id?: string | null;
    scope_of_work_text?: string | null;
    scopes?: BidScopeFormData[];
    stages?: BidStageFormData[];
    revisions?: BidRevisionFormData[];
    pricings?: BidPricingFormData[];
};

export type BidOptions = {
    printLayouts?: PrintLayoutOption[];
    assignedPrintLayoutId?: number | null;
    projects: BidProjectOption[];
    stageTypes: BidCatalogOption[];
    scopeTitles: BidCatalogOption[];
    products: BidCatalogOption[];
    services: BidCatalogOption[];
    pricingStatuses: BidCatalogOption[];
    scopeTextTemplates: BidTextTemplateOption[];
    shippingTextTemplates: BidTextTemplateOption[];
    preBids?: PreBidOption[];
    textFields?: BidTextFieldOption[];
    company?: BidCompanyOption;
    can: BidCapabilities;
    quotations?: BidQuotationOption[];
    assignees?: Array<{
        id: number;
        name: string;
    }>;
};

export type BidRevisionPayload = {
    id?: number;
    number: string;
    revision_date?: string | null;
    notes?: string | null;
    user_id?: number | null;
    user?: {
        id?: number | null;
        name?: string | null;
    } | null;
};

export type BidStagePayload = {
    id?: number;
    stage_type_id: number;
    name?: string | null;
    stage_date?: string | null;
    notes?: string | null;
};

export type BidScopeProductPayload = {
    id?: number;
    product_id?: number | null;
    name?: string | null;
    abbreviation?: string | null;
    kind?: string | null;
    service_id?: number | null;
    service_name?: string | null;
    location?: string | null;
    description?: string | null;
    quantity?: string | number | null;
    unit_bid?: string | number | null;
    extended?: string | number | null;
    allocated_handling?: string | number | null;
    combined_price?: string | number | null;
};

export type BidScopePayload = {
    id: number;
    title_id: number;
    name?: string | null;
    notations?: string | null;
    quantity?: string | number | null;
    unit_bid?: string | number | null;
    extended?: string | number | null;
    products: BidScopeProductPayload[];
};

export type BidPricingItemPayload = {
    id?: number;
    description: string;
    pricing_basis?: string | null;
    status_id?: number | null;
    status_name?: string | null;
    amount?: string | number | null;
};

export type BidPricingPayload = {
    id?: number;
    name: string;
    revision_date?: string | null;
    notes?: string | null;
    total?: string | null;
    items: BidPricingItemPayload[];
};

export type BidPayload = {
    id: number;
    uuid: string;
    notes?: string | null;
    bid_shipping_text_template_id?: number | null;
    bid_scope_text_template_id?: number | null;
    scope_of_work_text?: string | null;
    print_layout_id?: number | null;
    print_layout_version?: string | null;
    layout_elements?: {
        elements: unknown[];
        header_height?: number;
        header_background?: string;
        text_case?: string;
    } | null;
    include_signature?: boolean;
    project_price_ids?: number[];
    created_at?: string | null;
    updated_at?: string | null;
    project: {
        id?: number | null;
        name?: string | null;
        project_number?: string | null;
        site_address?: string | null;
        contractors?: Array<{
            id: number;
            name: string;
            contact_name?: string | null;
            email?: string | null;
            phone_number?: string | null;
        }>;
    };
    quotation?: {
        id: number;
        uuid: string;
        quotation_number: string;
        title: string;
    } | null;
    creator?: {
        id?: number | null;
        name?: string | null;
    } | null;
    assigned_to?: number | null;
    assignee?: {
        id?: number | null;
        name?: string | null;
    } | null;
    current_stage?: string | null;
    latest_total?: string | null;
    revisions?: BidRevisionPayload[];
    stages: BidStagePayload[];
    scopes: BidScopePayload[];
    pricings: BidPricingPayload[];
};

export type BidRevisionFormData = {
    id: string;
    number: string;
    revision_date: string;
    notes: string;
    user_id: string;
    user_name: string;
};

export type BidStageFormData = {
    stage_type_id: string;
    stage_date: string;
    notes: string;
};

export type BidScopeProductFormData = {
    product_id: string;
    service_id: string;
    location: string;
    description: string;
    quantity: string;
    unit_bid: string;
    extended: string;
    allocated_handling: string;
    combined_price: string;
};

export type BidScopeFormData = {
    title_id: string;
    scope_type: string;
    title_name: string;
    notations: string;
    products: BidScopeProductFormData[];
};

export type BidPricingItemFormData = {
    description: string;
    pricing_basis: string;
    status_id: string;
    amount: string;
};

export type BidPricingFormData = {
    name: string;
    revision_date: string;
    notes: string;
    items: BidPricingItemFormData[];
};

export type BidFormData = {
    project_id: string;
    project_price_ids: string[];
    assigned_to: string;
    quotation_id: string;
    notes: string;
    bid_shipping_text_template_id: string;
    bid_scope_text_template_id: string;
    scope_of_work_text: string;
    print_layout_id: string;
    print_layout_version: string;
    layout_elements: {
        elements: unknown[];
        header_height?: number;
        header_background?: string;
        text_case?: string;
    };
    include_signature: boolean;
    revisions: BidRevisionFormData[];
    stages: BidStageFormData[];
    scopes: BidScopeFormData[];
    pricings: BidPricingFormData[];
};

export type BidsPaginator = {
    data: BidPayload[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
};

export type BidStageSummary = {
    stage: string;
    count: number;
    total_amount: number;
    formatted_total: string;
};

export type BidListSummary = {
    stages: BidStageSummary[];
    total_count: number;
    total_amount: number;
    formatted_total_amount: string;
};

export const formatMoney = (value?: string | number | null) => {
    const amount = Number(value ?? 0);

    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(Number.isFinite(amount) ? amount : 0);
};

export const blankRevision = (userId = '', userName = ''): BidRevisionFormData => ({
    id: '',
    number: '',
    revision_date: '',
    notes: '',
    user_id: userId,
    user_name: userName,
});

export const blankStage = (): BidStageFormData => ({
    stage_type_id: '',
    stage_date: '',
    notes: '',
});

export const blankScopeProduct = (): BidScopeProductFormData => ({
    product_id: '',
    service_id: '',
    location: '',
    description: '',
    quantity: '',
    unit_bid: '',
    extended: '',
    allocated_handling: '',
    combined_price: '',
});

export const scopeProductDescription = (
    product: Pick<
        BidScopeProductPayload,
        'description' | 'name' | 'service_name'
    >,
) => {
    const typed = (product.description ?? '').trim();

    if (typed !== '') {
        return typed;
    }

    const name = (product.name ?? '').trim();
    const service = (product.service_name ?? '').trim();

    if (name && service) {
        return `${name} — ${service}`;
    }

    return name || service;
};

export const hasScopeLineValues = (line: BidScopeProductFormData) =>
    line.description.trim() !== '' ||
    line.product_id.trim() !== '' ||
    line.service_id.trim() !== '' ||
    line.location.trim() !== '' ||
    line.quantity.trim() !== '' ||
    line.unit_bid.trim() !== '' ||
    line.allocated_handling.trim() !== '' ||
    line.combined_price.trim() !== '';

export const blankScope = (): BidScopeFormData => ({
    title_id: '',
    scope_type: '',
    title_name: '',
    notations: '',
    products: [blankScopeProduct()],
});

export const combinedPriceAmount = (
    unitBid: string,
    allocatedHandling: string = '',
) => {
    const hasUnit = unitBid.trim() !== '';
    const hasAllocated = allocatedHandling.trim() !== '';
    const unit = hasUnit ? Number(unitBid) : 0;
    const allocated = hasAllocated ? Number(allocatedHandling) : 0;

    if (!hasUnit && !hasAllocated) {
        return '';
    }

    if ((hasUnit && !Number.isFinite(unit)) || (hasAllocated && !Number.isFinite(allocated))) {
        return '';
    }

    return (
        Math.round(
            ((hasUnit ? unit : 0) + (hasAllocated ? allocated : 0)) * 100,
        ) / 100
    ).toFixed(2);
};

export const scopeExtendedAmount = (
    quantity: string,
    unitBid: string,
    allocatedHandling: string = '',
    combinedPrice: string = '',
) => {
    const combined =
        combinedPrice.trim() !== ''
            ? combinedPrice
            : combinedPriceAmount(unitBid, allocatedHandling);

    if (combined === '') {
        return '';
    }

    const price = Number(combined);
    const hasQty = quantity.trim() !== '';
    const qty = hasQty ? Number(quantity) : 0;

    if (!Number.isFinite(price)) {
        return '';
    }

    if (hasQty && !Number.isFinite(qty)) {
        return '';
    }

    if (hasQty) {
        return (Math.round(qty * price * 100) / 100).toFixed(2);
    }

    return (Math.round(price * 100) / 100).toFixed(2);
};

export const lineExtendedAmount = (line: {
    quantity?: string | number | null;
    unit_bid?: string | number | null;
    allocated_handling?: string | number | null;
    combined_price?: string | number | null;
    extended?: string | number | null;
}) =>
    scopeExtendedAmount(
        String(line.quantity ?? ''),
        String(line.unit_bid ?? ''),
        String(line.allocated_handling ?? ''),
        String(line.combined_price ?? ''),
    ) ||
    (line.extended === null || line.extended === undefined
        ? ''
        : String(line.extended));

export const lineCombinedPrice = (line: {
    unit_bid?: string | number | null;
    allocated_handling?: string | number | null;
    combined_price?: string | number | null;
}) => {
    const stored = String(line.combined_price ?? '').trim();

    if (stored !== '') {
        const amount = Number(stored);

        return Number.isFinite(amount)
            ? (Math.round(amount * 100) / 100).toFixed(2)
            : '';
    }

    return combinedPriceAmount(
        String(line.unit_bid ?? ''),
        String(line.allocated_handling ?? ''),
    );
};

export const scopesTotalAmount = (scopes: BidScopeFormData[] = []) =>
    scopes.reduce((sum, scope) => {
        return (
            sum +
            (scope.products ?? []).reduce((lineSum, line) => {
                if (!hasScopeLineValues(line)) {
                    return lineSum;
                }

                const extended = Number(
                    scopeExtendedAmount(
                        line.quantity,
                        line.unit_bid,
                        line.allocated_handling,
                        line.combined_price,
                    ) ||
                        line.extended ||
                        0,
                );

                return lineSum + (Number.isFinite(extended) ? extended : 0);
            }, 0)
        );
    }, 0);

export const scopesCombinedPriceAmount = (
    scopes: BidScopeFormData[] = [],
) => {
    const prices = new Set<string>();

    scopes.forEach((scope) => {
        (scope.products ?? []).forEach((line) => {
            if (!hasScopeLineValues(line)) {
                return;
            }

            const price = lineCombinedPrice(line);

            if (price !== '') {
                prices.add(price);
            }
        });
    });

    return prices.size === 1 ? [...prices][0] : '';
};

export const lineMaterialsAmount = (line: {
    quantity?: string | number | null;
    unit_bid?: string | number | null;
}) => {
    const quantity = String(line.quantity ?? '').trim();
    const unitBid = String(line.unit_bid ?? '').trim();
    const qty = quantity === '' ? null : Number(quantity);
    const unit = unitBid === '' ? null : Number(unitBid);

    if (unit === null || !Number.isFinite(unit)) {
        return '';
    }

    if (qty === null) {
        return moneyAmount(unit);
    }

    if (!Number.isFinite(qty)) {
        return '';
    }

    return moneyAmount(qty * unit);
};

export const lineInstallationAmount = (line: {
    quantity?: string | number | null;
    allocated_handling?: string | number | null;
}) => {
    const quantity = String(line.quantity ?? '').trim();
    const allocatedRaw = String(line.allocated_handling ?? '').trim();
    const qty = quantity === '' ? null : Number(quantity);
    const allocated = allocatedRaw === '' ? null : Number(allocatedRaw);

    if (allocated === null || !Number.isFinite(allocated)) {
        return '';
    }

    if (qty === null) {
        return moneyAmount(allocated);
    }

    if (!Number.isFinite(qty)) {
        return '';
    }

    return moneyAmount(qty * allocated);
};

export const scopesMaterialsAmount = (scopes: BidScopeFormData[] = []) =>
    scopes.reduce((sum, scope) => {
        return (
            sum +
            (scope.products ?? []).reduce((lineSum, line) => {
                if (!hasScopeLineValues(line)) {
                    return lineSum;
                }

                const amount = Number(lineMaterialsAmount(line));

                return lineSum + (Number.isFinite(amount) ? amount : 0);
            }, 0)
        );
    }, 0);

export const scopesInstallationAmount = (scopes: BidScopeFormData[] = []) =>
    scopes.reduce((sum, scope) => {
        return (
            sum +
            (scope.products ?? []).reduce((lineSum, line) => {
                if (!hasScopeLineValues(line)) {
                    return lineSum;
                }

                const amount = Number(lineInstallationAmount(line));

                return lineSum + (Number.isFinite(amount) ? amount : 0);
            }, 0)
        );
    }, 0);

export const scopesUniqueLineAmount = (
    scopes: BidScopeFormData[] = [],
    pick: (line: BidScopeProductFormData) => string,
) => {
    const prices = new Set<string>();

    scopes.forEach((scope) => {
        (scope.products ?? []).forEach((line) => {
            if (!hasScopeLineValues(line)) {
                return;
            }

            const raw = pick(line).trim();

            if (raw === '') {
                return;
            }

            const amount = Number(raw);

            if (!Number.isFinite(amount)) {
                return;
            }

            prices.add(moneyAmount(amount));
        });
    });

    return prices.size === 1 ? [...prices][0] : '';
};

export const combinedPriceAmountFromBid = (bid?: BidPayload | null) => {
    const prices = new Set<string>();

    (bid?.scopes ?? []).forEach((scope) => {
        (scope.products ?? []).forEach((product) => {
            const price = lineCombinedPrice(product);

            if (price !== '') {
                prices.add(price);
            }
        });
    });

    return prices.size === 1 ? [...prices][0] : '';
};

const moneyAmount = (value: number) => (Math.round(value * 100) / 100).toFixed(2);

const decimalString = (value?: string | number | null) =>
    value === null || value === undefined ? '' : String(value);

const STATE_NAMES: Record<string, string> = {
    nj: 'new jersey',
    ny: 'new york',
    pa: 'pennsylvania',
    'new jersey': 'new jersey',
    'new york': 'new york',
    pennsylvania: 'pennsylvania',
};

const taxStateAbbreviation = (name: string) =>
    name
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .map((part) => part.charAt(0))
        .join('');

const normalizedStateName = (value?: string | null) => {
    const trimmed = (value ?? '').trim().toLowerCase();

    if (trimmed === '') {
        return '';
    }

    return STATE_NAMES[trimmed] ?? trimmed;
};

export const taxStateMatches = (
    taxStateName: string,
    projectState?: string | null,
) => {
    const project = normalizedStateName(projectState);
    const tax = normalizedStateName(taxStateName);

    if (!project || !tax) {
        return false;
    }

    if (tax === project) {
        return true;
    }

    return (
        taxStateAbbreviation(taxStateName).toLowerCase() ===
        (projectState ?? '').trim().toLowerCase()
    );
};

const rowSellPrice = (row?: {
    price?: string | number | null;
    markup_percent?: string | number | null;
    sell_price?: string | number | null;
} | null): number | null => {
    if (!row) {
        return null;
    }

    const precomputed = parseDecimal(String(row.sell_price ?? ''));

    if (precomputed !== null) {
        return precomputed;
    }

    return (
        applyMarkup(row.price, row.markup_percent) ??
        parseDecimal(String(row.price ?? ''))
    );
};

export const catalogSellPrice = (
    product?: BidCatalogOption,
    projectState?: string | null,
): number | null => {
    if (!product) {
        return null;
    }

    const rows = product.state_prices ?? [];
    const matched = rows.find((row) =>
        taxStateMatches(row.tax_state?.name ?? '', projectState),
    );
    const fromMatched = rowSellPrice(matched);

    if (fromMatched !== null) {
        return fromMatched;
    }

    const fromDefault =
        applyMarkup(product.price, product.markup_percent) ??
        parseDecimal(String(product.price ?? ''));

    if (fromDefault !== null) {
        return fromDefault;
    }

    const fromFallbackSell = parseDecimal(String(product.sell_price ?? ''));

    if (fromFallbackSell !== null) {
        return fromFallbackSell;
    }

    for (const row of rows) {
        const price = rowSellPrice(row);

        if (price !== null) {
            return price;
        }
    }

    return null;
};

export const lineAmountsForProduct = (
    productId: string,
    products: BidCatalogOption[] = [],
    projectState?: string | null,
    current?: Partial<BidScopeProductFormData>,
): Pick<BidScopeProductFormData, 'quantity' | 'unit_bid' | 'extended'> => {
    if (productId.trim() === '') {
        return {
            quantity: '',
            unit_bid: '',
            extended: '',
        };
    }

    const price = catalogSellPrice(
        products.find((item) => String(item.id) === productId),
        projectState,
    );
    const quantity =
        (current?.quantity ?? '').trim() !== '' ? (current?.quantity ?? '') : '1';
    const unitBid =
        price === null ? (current?.unit_bid ?? '') : moneyAmount(price);

    return {
        quantity,
        unit_bid: unitBid,
        extended: scopeExtendedAmount(
            quantity,
            unitBid,
            current?.allocated_handling ?? '',
        ),
    };
};

export const scopeTypeLabel = (value?: string | null) => {
    if (!value) {
        return '';
    }

    return value
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
};

export const scopesFromProject = (
    project?: BidProjectOption,
    titles: BidCatalogOption[] = [],
    products: BidCatalogOption[] = [],
    services: BidCatalogOption[] = [],
): BidScopeFormData[] => {
    const projectScopes = project?.scopes ?? [];

    if (projectScopes.length === 0) {
        return [blankScope()];
    }

    return projectScopes.map((scope) => {
        const titleName = scope.name || scopeTypeLabel(scope.type);
        const matchedTitle = titles.find(
            (title) => title.name.toLowerCase() === titleName.toLowerCase(),
        );
        const productName =
            products.find(
                (item) => String(item.id) === String(scope.product_id ?? ''),
            )?.name ?? '';
        const serviceName =
            services.find(
                (item) => String(item.id) === String(scope.service_id ?? ''),
            )?.name ?? '';
        const description = [productName, serviceName]
            .filter(Boolean)
            .join(' — ');
        const lines =
            description !== ''
                ? [
                      {
                          ...blankScopeProduct(),
                          product_id: scope.product_id
                              ? String(scope.product_id)
                              : '',
                          service_id: scope.service_id
                              ? String(scope.service_id)
                              : '',
                          description,
                          ...lineAmountsForProduct(
                              scope.product_id ? String(scope.product_id) : '',
                              products,
                              project?.site_state,
                          ),
                      },
                  ]
                : [blankScopeProduct()];

        return {
            title_id: matchedTitle ? String(matchedTitle.id) : '',
            scope_type: scope.type,
            title_name: titleName,
            notations: '',
            products: lines,
        };
    });
};

export const blankPricingItem = (): BidPricingItemFormData => ({
    description: '',
    pricing_basis: '',
    status_id: '',
    amount: '',
});

export const blankPricing = (name = 'Preliminary pricing'): BidPricingFormData => ({
    name,
    revision_date: '',
    notes: '',
    items: [blankPricingItem()],
});

export const emptyBidLayoutDesign = (): BidFormData['layout_elements'] => ({
    elements: [],
    header_height: 160,
    header_background: '#ffffff',
    text_case: 'original',
});

export const bidToFormData = (bid?: BidPayload): BidFormData => ({
    project_id: bid?.project?.id ? String(bid.project.id) : '',
    project_price_ids: (bid?.project_price_ids ?? []).map((id) => String(id)),
    assigned_to: bid?.assigned_to
        ? String(bid.assigned_to)
        : bid?.assignee?.id
          ? String(bid.assignee.id)
          : '',
    quotation_id: bid?.quotation?.id ? String(bid.quotation.id) : '',
    notes: bid?.notes ?? '',
    bid_shipping_text_template_id: bid?.bid_shipping_text_template_id
        ? String(bid.bid_shipping_text_template_id)
        : '',
    bid_scope_text_template_id: bid?.bid_scope_text_template_id
        ? String(bid.bid_scope_text_template_id)
        : '',
    scope_of_work_text: bid?.scope_of_work_text ?? '',
    print_layout_id: bid?.print_layout_id ? String(bid.print_layout_id) : '',
    print_layout_version: bid?.print_layout_version ?? '',
    layout_elements:
        bid?.layout_elements && Array.isArray(bid.layout_elements.elements)
            ? {
                  elements: bid.layout_elements.elements,
                  header_height: bid.layout_elements.header_height,
                  header_background: bid.layout_elements.header_background,
                  text_case: bid.layout_elements.text_case,
              }
            : emptyBidLayoutDesign(),
    include_signature: bid?.include_signature ?? true,
    revisions:
        bid?.revisions?.map((revision) => ({
            id: revision.id ? String(revision.id) : '',
            number: revision.number ?? '',
            revision_date: revision.revision_date ?? '',
            notes: revision.notes ?? '',
            user_id: revision.user_id ? String(revision.user_id) : '',
            user_name: revision.user?.name ?? '',
        })) ?? [],
    stages:
        bid?.stages?.length
            ? bid.stages.map((stage) => ({
                  stage_type_id: stage.stage_type_id
                      ? String(stage.stage_type_id)
                      : '',
                  stage_date: stage.stage_date ?? '',
                  notes: stage.notes ?? '',
              }))
            : [],
    scopes:
        bid?.scopes?.length
            ? bid.scopes.map((scope) => ({
                  title_id: scope.title_id ? String(scope.title_id) : '',
                  scope_type: '',
                  title_name: scope.name ?? '',
                  notations: scope.notations ?? '',
                  products:
                      scope.products?.length
                          ? scope.products.map((product) => {
                                const fallback =
                                    (scope.products?.length ?? 0) === 1
                                        ? {
                                              quantity: decimalString(
                                                  scope.quantity,
                                              ),
                                              unit_bid: decimalString(
                                                  scope.unit_bid,
                                              ),
                                              extended: decimalString(
                                                  scope.extended,
                                              ),
                                          }
                                        : {
                                              quantity: '',
                                              unit_bid: '',
                                              extended: '',
                                          };

                                return {
                                    product_id: product.product_id
                                        ? String(product.product_id)
                                        : '',
                                    service_id: product.service_id
                                        ? String(product.service_id)
                                        : '',
                                    location: product.location ?? '',
                                    description:
                                        scopeProductDescription(product),
                                    quantity:
                                        decimalString(product.quantity) ||
                                        fallback.quantity,
                                    unit_bid:
                                        decimalString(product.unit_bid) ||
                                        fallback.unit_bid,
                                    extended:
                                        decimalString(product.extended) ||
                                        fallback.extended,
                                    allocated_handling: decimalString(
                                        product.allocated_handling,
                                    ),
                                    combined_price:
                                        decimalString(product.combined_price) ||
                                        combinedPriceAmount(
                                            decimalString(product.unit_bid) ||
                                                fallback.unit_bid,
                                            decimalString(
                                                product.allocated_handling,
                                            ),
                                        ),
                                };
                            })
                          : [blankScopeProduct()],
              }))
            : [blankScope()],
    pricings:
        bid?.pricings?.length
            ? bid.pricings.map((pricing) => ({
                  name: pricing.name,
                  revision_date: pricing.revision_date ?? '',
                  notes: pricing.notes ?? '',
                  items:
                      pricing.items?.length
                          ? pricing.items.map((item) => ({
                                description: item.description,
                                pricing_basis: item.pricing_basis ?? '',
                                status_id: item.status_id
                                    ? String(item.status_id)
                                    : '',
                                amount:
                                    item.amount === null ||
                                    item.amount === undefined
                                        ? ''
                                        : String(item.amount),
                            }))
                          : [blankPricingItem()],
              }))
            : [blankPricing()],
});

const escapeHtml = (value: string) =>
    value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

const quotationLineAmount = (item: BidQuotationLineOption) => {
    if (item.extended !== null && item.extended !== undefined && item.extended !== '') {
        return String(item.extended);
    }

    const quantity = Number(item.quantity);
    const unit = Number(item.unit_price);

    if (!Number.isFinite(quantity) || !Number.isFinite(unit)) {
        return '';
    }

    return (Math.round(quantity * unit * 100) / 100).toFixed(2);
};

export const quotationImportHtml = (quotation: BidQuotationOption): string => {
    const items = quotation.line_items
        .map((item) => {
            const parts = [escapeHtml(item.description)];
            const amount = quotationLineAmount(item);

            if (item.quantity !== null && item.quantity !== undefined && item.quantity !== '') {
                parts.push(`Qty ${escapeHtml(String(item.quantity))}`);
            }

            if (amount !== '') {
                parts.push(escapeHtml(formatMoney(amount)));
            }

            return `<li>${parts.join(' — ')}</li>`;
        })
        .join('');

    return `<p>Imported from quotation ${escapeHtml(quotation.quotation_number)} — ${escapeHtml(quotation.title)}.</p>${items ? `<ul>${items}</ul>` : ''}`;
};

export const pricingFromQuotation = (
    quotation: BidQuotationOption,
): BidPricingFormData => ({
    name: `Imported from ${quotation.quotation_number}`,
    revision_date: '',
    notes: quotation.title,
    items: quotation.line_items.length
        ? quotation.line_items.map((item) => ({
              description: item.description,
              pricing_basis: [
                  item.quantity !== null && item.quantity !== undefined && item.quantity !== ''
                      ? `Qty ${item.quantity}`
                      : null,
                  item.size ? `Size ${item.size}` : null,
                  item.unit_price !== null &&
                  item.unit_price !== undefined &&
                  item.unit_price !== ''
                      ? formatMoney(item.unit_price)
                      : null,
              ]
                  .filter(Boolean)
                  .join(' × '),
              status_id: '',
              amount: quotationLineAmount(item),
          }))
        : [blankPricingItem()],
});
