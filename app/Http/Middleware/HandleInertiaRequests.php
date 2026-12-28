<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Services\SecurityQuizService;
use App\Support\AccessContext;
use App\Support\ApplicationDatabase;
use App\Support\BidAccess;
use App\Support\ClientPortalAccess;
use App\Support\ContactRequestGuard;
use App\Support\ContactRobotCheck;
use App\Support\Turnstile;
use App\Support\ContractorAccess;
use App\Support\DailyTaskAccess;
use App\Support\EmployeeAccess;
use App\Support\JobProgressAccess;
use App\Support\OshaSectionAccess;
use App\Support\ProductAccess;
use App\Support\ProjectAccess;
use App\Support\PublicSeo;
use App\Support\QualityControlAssignments;
use App\Support\QuotationAccess;
use App\Support\QuotationRevisionAssignments;
use App\Support\SecurityManualAccess;
use App\Support\ServiceAccess;
use App\Support\TakeoffAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Encrypt the Inertia history so cached pages (e.g. the dashboard) cannot
     * be restored from the browser's back/forward history after logout, where
     * the encryption key is rotated via Inertia::clearHistory().
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() instanceof User && $request->user()->canManageDatabase()) {
            cookie()->queue(cookie()->forget(ApplicationDatabase::RECOVERY_COOKIE));
        }

        if ($request->user()) {
            Inertia::encryptHistory();
        }

        return parent::handle($request, $next);
    }

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($request->attributes->get('application_database_missing')) {
            return [
                ...parent::share($request),
                'auth' => [
                    'user' => null,
                    'can' => [],
                ],
                'flash' => [
                    'success' => $request->session()->get('success'),
                    'error' => $request->session()->get('error'),
                    'importReport' => $request->session()->get('import_report'),
                ],
            ];
        }

        $company = Company::query()
            ->where('is_active', true)
            ->latest()
            ->first();

        return [
            ...parent::share($request),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'importReport' => $request->session()->get('import_report'),
                'counted_opening_id' => $request->session()->get('counted_opening_id'),
                'supplier_quote_id' => $request->session()->get('supplier_quote_id'),
                'created_openings' => $request->session()->get('created_openings'),
                'created_markup_id' => $request->session()->get('created_markup_id'),
                'created_section_id' => $request->session()->get('created_section_id'),
                'importedScopeText' => $request->session()->get('imported_scope_text'),
                'importedScopeTextTemplateId' => $request->session()->get('imported_scope_text_template_id'),
                'importedShippingText' => $request->session()->get('imported_shipping_text'),
                'importedShippingTextTemplateId' => $request->session()->get('imported_shipping_text_template_id'),
                'importedQuotationProposalText' => $request->session()->get('imported_quotation_proposal_text'),
                'importedQuotationProposalTextTemplateId' => $request->session()->get('imported_quotation_proposal_text_template_id'),
                'importedQuotationPricingText' => $request->session()->get('imported_quotation_pricing_text'),
                'importedQuotationPricingTextTemplateId' => $request->session()->get('imported_quotation_pricing_text_template_id'),
                'importedQuotationPricingBasisText' => $request->session()->get('imported_quotation_pricing_basis_text'),
                'importedQuotationPricingBasisTextTemplateId' => $request->session()->get('imported_quotation_pricing_basis_text_template_id'),
                'importedEmailTemplate' => $request->session()->get('imported_email_template'),
                'importedEmailTemplateName' => $request->session()->get('imported_email_template_name'),
                'importedSupplierQuotationEmail' => $request->session()->get('imported_supplier_quotation_email'),
                'importedContractEmail' => $request->session()->get('imported_contract_email'),
                'importedSupplierQuotationEmailTemplateId' => $request->session()->get('imported_supplier_quotation_email_template_id'),
                'createdTextField' => $request->session()->get('created_text_field'),
            ],
            'companyPhoneNumber' => $company?->contact_phone_number,
            'companyEmail' => $company?->email,
            'contactGuard' => ContactRequestGuard::issue(),
            'robotChallenge' => ContactRobotCheck::sharedPayload($request),
            'turnstileSiteKey' => Turnstile::enabled() ? Turnstile::siteKey() : null,
            'securityQuiz' => fn (): ?array => $request->user() instanceof User
                ? app(SecurityQuizService::class)->payload($request->user(), $request)
                : null,
            'publicSeo' => PublicSeo::forRequest($request),
            'dailyTasksPending' => fn (): int => $request->user() instanceof User
                ? DailyTaskAccess::pendingCount($request->user())
                : 0,
            'session' => [
                'idleTimeoutMinutes' => max(0, (int) config('session.idle_timeout_minutes')),
                'sessionLockMinutes' => self::sessionLockMinutes(),
            ],
            'impersonation' => $request->user() && $request->session()->has('impersonator_id')
                ? [
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                ]
                : null,
            'realtime' => fn (): ?array => $request->user() && config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key')
                ? [
                    'key' => config('broadcasting.connections.reverb.key'),
                    'host' => config('broadcasting.connections.reverb.options.host'),
                    'port' => (int) config('broadcasting.connections.reverb.options.port'),
                    'scheme' => config('broadcasting.connections.reverb.options.scheme'),
                ]
                : null,
            'auth' => [
                'user' => $request->user(),
                'clientManagerNav' => $request->user() instanceof User && $request->user()->usesClientManagerMenu(),
                'companyMaster' => $request->user() instanceof User && ClientPortalAccess::companyMaster($request->user()),
                'accessContext' => $request->user() instanceof User
                    ? AccessContext::payload($request->user())
                    : null,
                'permissionsRevision' => $request->user() instanceof User
                    ? $request->user()->permissionsRevision()
                    : null,
                'can' => [
                    'manageUsers' => $request->user()
                        ? Gate::forUser($request->user())->any(['view-users', 'create-users', 'update-users'])
                        : false,
                    'impersonateUsers' => $request->user() instanceof User
                        && $request->user()->isMaster()
                        && ! $request->session()->has('impersonator_id'),
                    'manageOwnAccount' => $request->user()?->canManageOwnAccount() ?? false,
                    'viewUsers' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-users')
                        : false,
                    'createUsers' => $request->user()
                        ? Gate::forUser($request->user())->allows('create-users')
                        : false,
                    'updateUsers' => $request->user()
                        ? Gate::forUser($request->user())->allows('update-users')
                        : false,
                    'viewUserActivity' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-user-activity')
                        : false,
                    'manageExpenses' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-expenses')
                        : false,
                    'manageProjectControl' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-project-control')
                        : false,
                    'openDailyTasks' => $request->user() instanceof User
                        && DailyTaskAccess::canOpen($request->user()),
                    'viewOshaSections' => $request->user() instanceof User
                        && OshaSectionAccess::canView($request->user()),
                    'manageOshaSections' => $request->user() instanceof User
                        && OshaSectionAccess::canManage($request->user()),
                    'correctRecords' => $request->user()?->canCorrectRecords() ?? false,
                    'manageDocumentColors' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-print-layouts')
                        : false,
                    'useInternalChat' => $request->user()
                        ? Gate::forUser($request->user())->allows('use-internal-chat')
                        : false,
                    'viewMailbox' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-mailbox')
                        : false,
                    'manageUserDefaults' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-user-defaults')
                        : false,
                    'manageMicrosoft365' => $request->user() instanceof User
                        && $request->user()->managesMicrosoft365(),
                    'viewCompany' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-company')
                        : false,
                    'createCompany' => $request->user()
                        ? Gate::forUser($request->user())->allows('create-company')
                        : false,
                    'updateCompany' => $request->user()
                        ? Gate::forUser($request->user())->allows('update-company')
                        : false,
                    'deleteCompany' => $request->user()
                        ? Gate::forUser($request->user())->allows('delete-company')
                        : false,
                    'manageAccess' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-access')
                        : false,
                    'manageClientUsers' => $request->user() instanceof User
                        && $request->user()->canManageClientUsers(),
                    'manageUserLevels' => $request->user()?->bypassesPermissionChecks() ?? false,
                    'viewContactsDirectory' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-contacts-directory')
                        : false,
                    'manageContactsDirectory' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-contacts-directory')
                        : false,
                    'manageFollowUps' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-follow-ups')
                        : false,
                    'managePriceRequests' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-price-requests')
                        : false,
                    'manageEmailTemplates' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-email-templates')
                        : false,
                    'logCommunications' => $request->user()
                        ? Gate::forUser($request->user())->allows('log-communications')
                        : false,
                    'manageNotifications' => $request->user()
                        ? Gate::forUser($request->user())->allows('manage-notifications')
                        : false,
                    'viewProjects' => $request->user()
                        ? ProjectAccess::canView($request->user())
                        : false,
                    'viewLeads' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-leads')
                        : false,
                    'viewDocumentScanner' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-document-scanner')
                        : false,
                    'viewContractSignings' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-contract-signings')
                        : false,
                    'viewContracts' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-contracts')
                        : false,
                    'createProjects' => $request->user()
                        ? ProjectAccess::canCreate($request->user())
                        : false,
                    'updateProjects' => $request->user()
                        ? ProjectAccess::canUpdate($request->user())
                        : false,
                    'deleteProjects' => $request->user()
                        ? ProjectAccess::canDelete($request->user())
                        : false,
                    'viewProjectCompanies' => $request->user()
                        ? ProjectAccess::canViewCompanies($request->user())
                        : false,
                    'viewProjectAddendums' => $request->user()
                        ? ProjectAccess::canViewAddendums($request->user())
                        : false,
                    'viewProjectPrices' => $request->user()
                        ? ProjectAccess::canViewPrices($request->user())
                        : false,
                    'viewProjectRevisions' => $request->user()
                        ? ProjectAccess::canViewRevisions($request->user())
                        : false,
                    'viewSensitiveProjectFields' => $request->user()
                        ? ProjectAccess::canViewSensitiveFields($request->user())
                        : false,
                    'viewBids' => $request->user()
                        ? BidAccess::canView($request->user())
                        : false,
                    'viewGovernmentOpportunities' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-government-opportunities')
                        : false,
                    'createBids' => $request->user()
                        ? BidAccess::canCreate($request->user())
                        : false,
                    'updateBids' => $request->user()
                        ? BidAccess::canUpdate($request->user())
                        : false,
                    'deleteBids' => $request->user()
                        ? BidAccess::canDelete($request->user())
                        : false,
                    'viewBidPage' => $request->user()
                        ? BidAccess::canViewPage($request->user())
                        : false,
                    'viewBidStages' => $request->user()
                        ? BidAccess::canViewStages($request->user())
                        : false,
                    'viewBidRevisions' => $request->user()
                        ? BidAccess::canViewRevisions($request->user())
                        : false,
                    'viewQuotations' => $request->user()
                        ? QuotationAccess::canView($request->user())
                        : false,
                    'createQuotations' => $request->user()
                        ? QuotationAccess::canCreate($request->user())
                        : false,
                    'updateQuotations' => $request->user()
                        ? QuotationAccess::canUpdate($request->user())
                        : false,
                    'deleteQuotations' => $request->user()
                        ? QuotationAccess::canDelete($request->user())
                        : false,
                    'viewProducts' => $request->user()
                        ? ProductAccess::canView($request->user())
                        : false,
                    'createProducts' => $request->user()
                        ? ProductAccess::canCreate($request->user())
                        : false,
                    'updateProducts' => $request->user()
                        ? ProductAccess::canUpdate($request->user())
                        : false,
                    'deleteProducts' => $request->user()
                        ? ProductAccess::canDelete($request->user())
                        : false,
                    'viewServices' => $request->user()
                        ? ServiceAccess::canView($request->user())
                        : false,
                    'createServices' => $request->user()
                        ? ServiceAccess::canCreate($request->user())
                        : false,
                    'updateServices' => $request->user()
                        ? ServiceAccess::canUpdate($request->user())
                        : false,
                    'deleteServices' => $request->user()
                        ? ServiceAccess::canDelete($request->user())
                        : false,
                    'viewContractors' => $request->user()
                        ? ContractorAccess::canView($request->user())
                        : false,
                    'createContractors' => $request->user()
                        ? ContractorAccess::canCreate($request->user())
                        : false,
                    'updateContractors' => $request->user()
                        ? ContractorAccess::canUpdate($request->user())
                        : false,
                    'deleteContractors' => $request->user()
                        ? ContractorAccess::canDelete($request->user())
                        : false,
                    'viewSystemUpdates' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-system-updates')
                        : false,
                    'manageDatabase' => $request->user() instanceof User && $request->user()->canManageDatabase(),
                    'viewDashboard' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-dashboard')
                        : false,
                    'viewSecurityManual' => $request->user() instanceof User
                        ? SecurityManualAccess::canView($request->user())
                        : false,
                    'manageSecurityManual' => $request->user() instanceof User
                        ? SecurityManualAccess::canManage($request->user())
                        : false,
                    'manageClientTeam' => $request->user()
                        ? ClientPortalAccess::canManageTeam($request->user())
                        : false,
                    'viewClientPortal' => $request->user()
                        ? ClientPortalAccess::canOpen($request->user())
                        : false,
                    'viewJobProgress' => $request->user() instanceof User
                        ? JobProgressAccess::canOpen($request->user())
                        : false,
                    'sendQualityControlReports' => $request->user() instanceof User
                        ? QualityControlAssignments::canSend($request->user())
                        : false,
                    'createScheduleTasks' => $request->user()
                        ? Gate::forUser($request->user())->allows('create-schedule-tasks')
                        : false,
                    'updateScheduleTasks' => $request->user()
                        ? Gate::forUser($request->user())->allows('update-schedule-tasks')
                        : false,
                    'viewWorkSchedule' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-work-schedule')
                        : false,
                    'viewAttendance' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-attendance')
                        : false,
                    'viewMySchedule' => $request->user()
                        ? Gate::forUser($request->user())->allows('view-my-schedule')
                        : false,
                    'viewEmployees' => $request->user()
                        ? EmployeeAccess::canView($request->user())
                        : false,
                    'createEmployees' => $request->user()
                        ? EmployeeAccess::canCreate($request->user())
                        : false,
                    'updateEmployees' => $request->user()
                        ? EmployeeAccess::canUpdate($request->user())
                        : false,
                    'deleteEmployees' => $request->user()
                        ? EmployeeAccess::canDelete($request->user())
                        : false,
                    'viewTakeoffs' => $request->user()
                        ? TakeoffAccess::canView($request->user())
                        : false,
                    'createTakeoffs' => $request->user()
                        ? TakeoffAccess::canCreate($request->user())
                        : false,
                    'updateTakeoffs' => $request->user()
                        ? TakeoffAccess::canUpdate($request->user())
                        : false,
                    'approveTakeoffs' => $request->user()
                        ? TakeoffAccess::canApprove($request->user())
                        : false,
                    'viewTakeoffPricing' => $request->user()
                        ? TakeoffAccess::canViewPricing($request->user())
                        : false,
                    'viewTakeoffListOpenings' => $request->user()
                        ? TakeoffAccess::canViewListOpenings($request->user())
                        : false,
                    'viewTakeoffListSelling' => $request->user()
                        ? TakeoffAccess::canViewListSelling($request->user())
                        : false,
                    'viewTakeoffDrawings' => $request->user()
                        ? TakeoffAccess::canViewDrawings($request->user())
                        : false,
                    'viewTakeoffPricingMethod' => $request->user()
                        ? TakeoffAccess::canViewPricingMethod($request->user())
                        : false,
                    'viewTakeoffOpenings' => $request->user()
                        ? TakeoffAccess::canViewOpenings($request->user())
                        : false,
                    'viewTakeoffOpeningQuotes' => $request->user()
                        ? TakeoffAccess::canViewOpeningQuotes($request->user())
                        : false,
                    'viewTakeoffOpeningProducts' => $request->user()
                        ? TakeoffAccess::canViewOpeningProducts($request->user())
                        : false,
                    'viewTakeoffSummarization' => $request->user()
                        ? TakeoffAccess::canViewSummarization($request->user())
                        : false,
                    'viewTakeoffRevisions' => $request->user()
                        ? TakeoffAccess::canViewRevisions($request->user())
                        : false,
                    'exportTakeoffs' => $request->user()
                        ? TakeoffAccess::canExport($request->user())
                        : false,
                    'convertTakeoffs' => $request->user()
                        ? TakeoffAccess::canConvert($request->user())
                        : false,
                ],
                'systemUpdatesUnread' => fn (): int => $request->user()
                    ? SystemUpdate::unreadCountFor($request->user())
                    : 0,
                'notifications' => $request->user() && Gate::forUser($request->user())->allows('manage-notifications')
                    ? [
                        'unreadCount' => $request->user()->unreadNotifications()->count(),
                        'latestUnread' => $request->user()
                            ->unreadNotifications()
                            ->latest()
                            ->limit(5)
                            ->get()
                            ->map(fn ($notification): array => [
                                'id' => $notification->id,
                                'title' => $notification->data['title'] ?? 'Notification',
                                'name' => $notification->data['name'] ?? null,
                                'email' => $notification->data['email'] ?? null,
                                'phoneNumber' => $notification->data['phone_number'] ?? null,
                                'organization' => $notification->data['organization'] ?? null,
                                'projectType' => $notification->data['project_type'] ?? null,
                                'message' => $notification->data['message'] ?? null,
                                'contactSubmissionId' => $notification->data['contact_submission_id'] ?? null,
                                'createdAt' => $notification->created_at?->toISOString(),
                                'readAt' => $notification->read_at?->toISOString(),
                                'isRead' => $notification->read(),
                            ])
                            ->values(),
                    ]
                    : [
                        'unreadCount' => 0,
                        'latestUnread' => [],
                    ],
                'revisionAssignments' => fn (): array => $request->user()
                    ? QuotationRevisionAssignments::pendingFor($request->user())
                    : ['count' => 0, 'items' => []],
            ],
        ];
    }

    private static function sessionLockMinutes(): int
    {
        $idle = max(0, (int) config('session.idle_timeout_minutes'));

        if ($idle <= 1) {
            return 0;
        }

        return min(5, max(1, intdiv($idle, 2)));
    }
}
