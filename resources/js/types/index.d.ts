export interface User {
    id: number;
    uuid: string;
    name: string;
    email: string;
    profile_title?: string | null;
    email_verified_at?: string;
    avatar?: string | null;
    avatar_url?: string | null;
    signature_path?: string | null;
    signature_url?: string | null;
    initials?: string;
    last_login_at?: string | null;
    dashboard_theme?: string | null;
    dashboard_gradient?: string | null;
    dashboard_surface?: string | null;
    level?: {
        id: number;
        name: string;
    } | null;
}

export interface AppNotification {
    id: string;
    title: string;
    name?: string | null;
    email?: string | null;
    phoneNumber?: string | null;
    organization?: string | null;
    address?: string | null;
    state?: string | null;
    country?: string | null;
    projectType?: string | null;
    message?: string | null;
    status?: string | null;
    contactSubmissionId?: number | null;
    createdAt?: string | null;
    readAt?: string | null;
    isRead?: boolean;
}

export interface Contact {
    id: number;
    uuid: string;
    name: string;
    email: string;
    phone_number?: string | null;
    company?: string | null;
    title?: string | null;
    notes?: string | null;
    is_active?: boolean;
    created_at?: string | null;
}

export interface SentEmail {
    id: number;
    recipientName?: string | null;
    recipientEmail: string;
    subject: string;
    message?: string | null;
    sentByName?: string | null;
    sentAt?: string | null;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        clientManagerNav?: boolean;
        companyMaster?: boolean;
        permissionsRevision?: string | null;
        accessContext?: {
            levelId?: number | null;
            levelName?: string | null;
            scope?: string | null;
            companyId?: number | null;
            companyName?: string | null;
            companyKind?: string | null;
            actingAsSuperAdmin?: boolean;
            holdsSuperAdmin?: boolean;
            canSwitch?: boolean;
            choices?: Array<{
                user_level_id: number;
                level_name?: string | null;
                scope?: string | null;
                company_id?: number | null;
                client_company_id?: number | null;
                company_name?: string | null;
                is_default?: boolean;
            }>;
        } | null;
        can: {
            manageUsers: boolean;
            impersonateUsers?: boolean;
            manageOwnAccount: boolean;
            viewUsers: boolean;
            createUsers: boolean;
            updateUsers: boolean;
            viewUserActivity: boolean;
            manageExpenses: boolean;
            manageProjectControl?: boolean;
            openDailyTasks?: boolean;
            viewOshaSections?: boolean;
            manageOshaSections?: boolean;
            correctRecords?: boolean;
            manageDocumentColors: boolean;
            viewMailbox?: boolean;
            manageUserDefaults?: boolean;
            manageMicrosoft365?: boolean;
            useInternalChat?: boolean;
            viewCompany: boolean;
            createCompany?: boolean;
            updateCompany?: boolean;
            deleteCompany?: boolean;
            manageAccess: boolean;
            manageClientUsers?: boolean;
            manageUserLevels?: boolean;
            manageNotifications: boolean;
            viewContactsDirectory: boolean;
            manageContactsDirectory: boolean;
            manageFollowUps: boolean;
            managePriceRequests: boolean;
            manageEmailTemplates: boolean;
            logCommunications: boolean;
            viewProjects: boolean;
            viewLeads: boolean;
            viewDocumentScanner: boolean;
            viewContractSignings: boolean;
            viewContracts: boolean;
            createProjects: boolean;
            updateProjects: boolean;
            deleteProjects: boolean;
            viewProjectCompanies: boolean;
            viewProjectAddendums: boolean;
            viewProjectPrices: boolean;
            viewProjectRevisions: boolean;
            viewSensitiveProjectFields: boolean;
            viewBids: boolean;
            viewGovernmentOpportunities?: boolean;
            createBids: boolean;
            updateBids: boolean;
            deleteBids: boolean;
            viewBidPage: boolean;
            viewBidStages: boolean;
            viewBidRevisions: boolean;
            viewQuotations: boolean;
            createQuotations: boolean;
            updateQuotations: boolean;
            deleteQuotations: boolean;
            viewProducts: boolean;
            createProducts: boolean;
            updateProducts: boolean;
            deleteProducts: boolean;
            viewServices: boolean;
            createServices: boolean;
            updateServices: boolean;
            deleteServices: boolean;
            viewContractors: boolean;
            createContractors: boolean;
            updateContractors: boolean;
            deleteContractors: boolean;
            viewMySchedule?: boolean;
            viewJobProgress?: boolean;
            sendQualityControlReports?: boolean;
            createScheduleTasks?: boolean;
            updateScheduleTasks?: boolean;
            deleteScheduleTasks?: boolean;
            viewWorkSchedule?: boolean;
            viewAttendance?: boolean;
        manageClientTeam?: boolean;
        viewClientPortal?: boolean;
            viewDashboard?: boolean;
            viewSystemUpdates?: boolean;
            manageDatabase?: boolean;
            viewEmployees: boolean;
            createEmployees: boolean;
            updateEmployees: boolean;
            deleteEmployees: boolean;
            viewTakeoffs: boolean;
            createTakeoffs: boolean;
            updateTakeoffs: boolean;
            approveTakeoffs: boolean;
            viewTakeoffPricing: boolean;
            viewTakeoffListOpenings: boolean;
            viewTakeoffListSelling: boolean;
            viewTakeoffDrawings: boolean;
            viewTakeoffPricingMethod: boolean;
            viewTakeoffOpenings: boolean;
            viewTakeoffOpeningQuotes: boolean;
            viewTakeoffOpeningProducts: boolean;
            viewTakeoffSummarization: boolean;
            viewTakeoffRevisions: boolean;
            exportTakeoffs: boolean;
            convertTakeoffs: boolean;
        };
        systemUpdatesUnread?: number;
        notifications: {
            unreadCount: number;
            latestUnread: AppNotification[];
        };
        revisionAssignments?: {
            count: number;
            items: RevisionAssignment[];
        };
    };
    session: {
        idleTimeoutMinutes: number;
        sessionLockMinutes?: number;
    };
    contactGuard?: string | null;
    robotChallenge?: {
        prompt?: string;
        question?: string;
        token: string;
        tiles?: Array<{
            id: string;
            icon: string;
            label: string;
        }>;
    } | null;
    turnstileSiteKey?: string | null;
    securityQuiz?: {
        required: boolean;
        offerRefresher?: boolean;
        allowReplay?: boolean;
        attemptId?: number;
        questions?: Array<{
            id: number;
            code: string;
            topic: string;
            prompt: string;
            answered: boolean;
            choices: Array<{
                id: number;
                code: string;
                label: string;
            }>;
        }>;
        mastery?: {
            status: string;
            qualified: boolean;
            completedQuizzes: number;
            requiredQuizzes: number;
            accuracy: number;
            target: number;
            topicsCovered: number;
            topicsRequired: number;
            topics?: Array<{
                code: string;
                covered: boolean;
            }>;
        };
    } | null;
    realtime?: RealtimeConfig | null;
    impersonation?: {
        name: string;
        email: string;
    } | null;
    flash?: {
        success?: string | null;
        error?: string | null;
        counted_opening_id?: number | null;
        supplier_quote_id?: number | null;
        importedScopeText?: string | null;
        importedScopeTextTemplateId?: number | null;
        importedShippingText?: string | null;
        importedShippingTextTemplateId?: number | null;
        importedQuotationProposalText?: string | null;
        importedQuotationProposalTextTemplateId?: number | null;
        importedQuotationPricingText?: string | null;
        importedQuotationPricingTextTemplateId?: number | null;
        importedQuotationPricingBasisText?: string | null;
        importedQuotationPricingBasisTextTemplateId?: number | null;
        importedEmailTemplate?: string | null;
        importedEmailTemplateName?: string | null;
        importedContractEmail?: string | null;
        importedSupplierQuotationEmail?: string | null;
        importedSupplierQuotationEmailTemplateId?: number | null;
        createdTextField?: {
            id: number;
            key: string;
            name: string;
            source?: string | null;
            value?: string | null;
        } | null;
    };
};

export interface RevisionAssignment {
    uuid: string;
    number: string;
    title: string | null;
    status: string | null;
    notes: string | null;
    response: 'accepted' | 'declined' | null;
    assigned_at: string | null;
    responded_at: string | null;
    assigned_by: string | null;
    responsible: string | null;
    quotation: {
        uuid: string;
        number: string | null;
        title: string | null;
        url: string;
    } | null;
}

export interface RealtimeConfig {
    key: string;
    host: string | null;
    port: number;
    scheme: string;
}
