import type { Paginator } from '@/Components/PaginationNav';

export type OpportunityFilters = {
    keywords: string | null;
    state: string | null;
    type: string | null;
    posted_from: string | null;
    posted_to: string | null;
    deadline_from: string | null;
    deadline_to: string | null;
    naics: string | null;
    sort: string;
    direction: 'asc' | 'desc';
};

export type OpportunityRow = {
    id: number;
    notice_id: string;
    title: string;
    solicitation_number?: string | null;
    agency?: string | null;
    type?: string | null;
    posted_date?: string | null;
    response_deadline?: string | null;
    location: string;
    address: string;
    document_count: number;
    state?: string | null;
    naics_code?: string | null;
    status: string;
    sam_url?: string | null;
};

export type OpportunityDetail = OpportunityRow & {
    base_type?: string | null;
    archive_date?: string | null;
    set_aside?: string | null;
    classification_code?: string | null;
    place_of_performance_street?: string | null;
    place_of_performance_street2?: string | null;
    place_of_performance_city?: string | null;
    place_of_performance_state?: string | null;
    place_of_performance_zip?: string | null;
    ui_link?: string | null;
    resource_links: string[];
    scope_of_work?: string | null;
    scope_error?: string | null;
    last_synced_at?: string | null;
    office: {
        city?: string | null;
        state?: string | null;
        zip?: string | null;
    };
    raw_data?: Record<string, unknown> | null;
};

export type OpportunityQuota = {
    exhausted: boolean;
    message: string | null;
    recorded_at: string | null;
};

export type OpportunitySummary = {
    total: number;
    new: number;
    upcoming_deadlines: number;
    by_state: Array<{ state: string; total: number }>;
    recent: OpportunityRow[];
};

export type OpportunityPaginator = Paginator & {
    data: OpportunityRow[];
};
