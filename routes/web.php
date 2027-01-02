<?php

use App\Http\Controllers\AccessContextController;
use App\Http\Controllers\AddressAutocompleteController;
use App\Http\Controllers\Admin\AccessControlController;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AddendumReadingController;
use App\Http\Controllers\Admin\AiDraftController;
use App\Http\Controllers\Admin\AnalysisDashboardController;
use App\Http\Controllers\Admin\BidCatalogController;
use App\Http\Controllers\Admin\BidController;
use App\Http\Controllers\Admin\CertificationController;
use App\Http\Controllers\Admin\ClientCompanyController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\ConstructionAnalysisController;
use App\Http\Controllers\Admin\ContactController;
use App\Http\Controllers\Admin\ContractorController;
use App\Http\Controllers\Admin\ContractSigningController;
use App\Http\Controllers\Admin\DailyOshaMeetingController;
use App\Http\Controllers\Admin\DailyTaskController;
use App\Http\Controllers\Admin\DailyTaskTitleController;
use App\Http\Controllers\Admin\DatabaseController;
use App\Http\Controllers\Admin\DocumentSettingController;
use App\Http\Controllers\Admin\DrawingCrossReferenceController;
use App\Http\Controllers\Admin\DrawingDetectionController;
use App\Http\Controllers\Admin\EditorImageController;
use App\Http\Controllers\Admin\EmployeeAttendanceController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeWorkScheduleController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\InstallationEstimateController;
use App\Http\Controllers\Admin\JobProgressController;
use App\Http\Controllers\Admin\JobTitleController;
use App\Http\Controllers\Admin\LanguageController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\ManufacturerRfqController;
use App\Http\Controllers\Admin\MicrosoftAccountController;
use App\Http\Controllers\Admin\MyScheduleController;
use App\Http\Controllers\Admin\OshaSectionController;
use App\Http\Controllers\Admin\PresenceController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProfessionController;
use App\Http\Controllers\Admin\ProjectClientAccessController;
use App\Http\Controllers\Admin\ProjectContractController;
use App\Http\Controllers\Admin\ProjectControlController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ProposalEmailController;
use App\Http\Controllers\Admin\QuickSearchController;
use App\Http\Controllers\Admin\QuotationController;
use App\Http\Controllers\Admin\QuotationRevisionAssignmentController;
use App\Http\Controllers\Admin\RecordCorrectionController;
use App\Http\Controllers\Admin\SamGovOpportunityController;
use App\Http\Controllers\Admin\SecurityManualController;
use App\Http\Controllers\Admin\SecurityQuizReportController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SignatureController;
use App\Http\Controllers\Admin\SkillController;
use App\Http\Controllers\Admin\SupplierQuotationController;
use App\Http\Controllers\Admin\SystemUpdateController;
use App\Http\Controllers\Admin\TakeoffController;
use App\Http\Controllers\Admin\TakeoffQuoteRequestController;
use App\Http\Controllers\Admin\TakeoffWorkspaceController;
use App\Http\Controllers\Admin\UserActivityController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserDefaultsController;
use App\Http\Controllers\Admin\UserLevelController;
use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\ClientPaymentController;
use App\Http\Controllers\ClientPortalController;
use App\Http\Controllers\ClientTeamController;
use App\Http\Controllers\ContactDirectory\AddressTypeController;
use App\Http\Controllers\ContactDirectory\ContactCompanyController;
use App\Http\Controllers\ContactDirectory\ContactDirectoryController;
use App\Http\Controllers\ContactDirectory\ContactDirectoryInquiryController;
use App\Http\Controllers\ContactDirectory\ContactEmailController;
use App\Http\Controllers\ContactDirectory\ContactTypeController;
use App\Http\Controllers\ContactDirectory\EmailTemplateController;
use App\Http\Controllers\ContactDirectory\FollowUpController;
use App\Http\Controllers\ContactDirectory\FollowUpTaskOptionController;
use App\Http\Controllers\ContactDirectory\MyDayController;
use App\Http\Controllers\ContactDirectory\PhoneLabelController;
use App\Http\Controllers\ContactDirectory\PriceRequestController;
use App\Http\Controllers\ContactDirectory\SupplierQuoteController;
use App\Http\Controllers\ContactSubmissionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardThemeController;
use App\Http\Controllers\InternalChatController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MailboxAiComposeController;
use App\Http\Controllers\MailboxAiDraftController;
use App\Http\Controllers\MailboxController;
use App\Http\Controllers\MailboxReplyAssistController;
use App\Http\Controllers\MailboxReplyWatchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicHelpController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SecurityQuizController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\TwilioWebhookController;
use App\Http\Controllers\TwoFactorSettingsController;
use App\Http\Controllers\WebAuthn\WebAuthnRegisterController;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

$publicPages = function (string $namePrefix = ''): void {
    Route::get('/', function () {
        $company = Company::query()
            ->where('is_active', true)
            ->latest()
            ->first();

        return Inertia::render('Home', [
            'companyPhoneNumber' => $company?->contact_phone_number,
            'canonicalUrl' => url()->current(),
        ]);
    })->name($namePrefix.'home');

    Route::get('/about', function () {
        return Inertia::render('About', [
            'canonicalUrl' => url()->current(),
        ]);
    })->name($namePrefix.'about');

    Route::get('/certifications', function () {
        return Inertia::render('Certifications', [
            'canonicalUrl' => url()->current(),
        ]);
    })->name($namePrefix.'certifications');

    Route::get('/privacy-policy', [LegalPageController::class, 'privacy'])->name($namePrefix.'privacy-policy');
    Route::get('/terms-and-conditions', [LegalPageController::class, 'terms'])->name($namePrefix.'terms-and-conditions');
    Route::get('/sms-opt-in', [LegalPageController::class, 'smsOptIn'])->name($namePrefix.'sms-opt-in');

    Route::get('/services/{service}', function (string $service) {
        $groups = config('public_service_groups');

        if (is_array($groups) && array_key_exists($service, $groups)) {
            return Inertia::render('Services/Group', [
                'groupKey' => $groups[$service],
                'groupSlug' => $service,
                'canonicalUrl' => url()->current(),
            ]);
        }

        $services = config('public_services');

        abort_unless(is_array($services) && array_key_exists($service, $services), 404);

        return Inertia::render('Services/Show', [
            'serviceKey' => $services[$service],
            'serviceSlug' => $service,
            'canonicalUrl' => url()->current(),
        ]);
    })->name($namePrefix.'services.show');

    Route::get('/contact', [ContactSubmissionController::class, 'create'])
        ->name($namePrefix.'contact');
    Route::get('/register-request', [ContactSubmissionController::class, 'registerRequest'])
        ->name($namePrefix.'register-request');
};

$publicPages();
Route::prefix('es')->group(function () use ($publicPages): void {
    $publicPages('es.');
});
Route::post('/contact', [ContactSubmissionController::class, 'store'])
    ->middleware('throttle:5,1,contact-store')
    ->name('contact.store');

Route::post('/presence/ping', [PresenceController::class, 'ping'])
    ->middleware('auth')
    ->name('presence.ping');
Route::get('/presence', [PresenceController::class, 'index'])
    ->middleware(['auth', 'verified', 'can:view-presence'])
    ->name('presence.index');
Route::get('/presence/{user}/activities', [PresenceController::class, 'activities'])
    ->middleware(['auth', 'verified', 'can:view-presence'])
    ->name('presence.activities');

Route::post('/authorize-net/webhook', [ClientPaymentController::class, 'webhook'])
    ->name('authorize-net.webhook');
Route::post('/webhooks/twilio', [TwilioWebhookController::class, 'store'])
    ->middleware('throttle:60,1,twilio-webhook-status')
    ->name('twilio.webhook.status');

Route::get('/contract-signature/{signing}', [ContractSigningController::class, 'sign'])
    ->middleware('signed')
    ->name('contract-signature.show');
Route::post('/contract-signature/{signing}', [ContractSigningController::class, 'storeSignature'])
    ->middleware('signed')
    ->name('contract-signature.store');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified', 'prevent-back-history', 'can:view-dashboard'])
    ->name('dashboard');

Route::get('/api/address/autocomplete', AddressAutocompleteController::class)
    ->middleware(['prevent-back-history', 'throttle:60,1,address-autocomplete'])
    ->name('address.autocomplete');

Route::get('/api/ai-chat/searches', [AiAssistantController::class, 'index'])
    ->middleware(['auth', 'verified', 'prevent-back-history', 'can:view-dashboard'])
    ->name('ai-assistant.searches');
Route::post('/api/ai-chat', [AiAssistantController::class, 'store'])
    ->middleware(['auth', 'verified', 'prevent-back-history', 'can:view-dashboard'])
    ->name('ai-assistant.chat');

Route::post('/api/public-help', [PublicHelpController::class, 'store'])
    ->middleware('throttle:12,1,public-help')
    ->name('public-help.chat');

Route::middleware(['auth', 'verified', 'prevent-back-history', 'can:view-client-portal'])
    ->prefix('portal')
    ->name('portal.')
    ->group(function () {
        Route::get('/', [ClientPortalController::class, 'index'])->name('index');
        Route::get('/photos/{photo}', [ClientPortalController::class, 'photo'])->name('photos.show');
        Route::get('/quality-reports/{report}', [ClientPortalController::class, 'qualityReport'])->name('quality-reports.show');
        Route::get('/projects/{project}', [ClientPortalController::class, 'show'])->name('projects.show');
        Route::post('/projects/{project}/photos', [ClientPortalController::class, 'storePhoto'])->name('photos.store');
        Route::post('/projects/{project}/inquiries', [ClientPortalController::class, 'storeInquiry'])->name('inquiries.store');
        Route::post('/quotations/{quotation}/approve', [ClientPortalController::class, 'approveQuotation'])->name('quotations.approve');
        Route::prefix('payments')->name('payments.')->group(function () {
            Route::get('/', [ClientPaymentController::class, 'show'])->name('show');
            Route::post('/method', [ClientPaymentController::class, 'storeMethod'])->name('method.store');
            Route::delete('/method', [ClientPaymentController::class, 'destroyMethod'])->name('method.destroy');
            Route::post('/', [ClientPaymentController::class, 'storePayment'])->name('store');
            Route::patch('/terms/{term}', [ClientPaymentController::class, 'updateTerm'])->name('terms.update');
            Route::post('/terms/{term}/pay', [ClientPaymentController::class, 'payTerm'])->name('terms.pay');
        });
        Route::middleware('can:manage-client-team')->prefix('team')->name('team.')->group(function () {
            Route::get('/', [ClientTeamController::class, 'index'])->name('index');
            Route::post('/', [ClientTeamController::class, 'store'])->name('store');
            Route::patch('/{member}', [ClientTeamController::class, 'update'])->name('update');
            Route::delete('/{member}', [ClientTeamController::class, 'destroy'])->name('destroy');
        });
    });

Route::middleware(['auth', 'verified', 'prevent-back-history', 'can:manage-profile'])->group(function () {
    Route::get('/appearance', [DashboardThemeController::class, 'edit'])->name('appearance.edit');
    Route::patch('/appearance', [DashboardThemeController::class, 'update'])->name('appearance.update');
});

Route::middleware(['auth', 'prevent-back-history'])->group(function () {
    Route::get('/permissions/revision', function () {
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        return response()->json(['revision' => $user->permissionsRevision()]);
    })->name('permissions.revision');
    Route::delete('/impersonation', [ImpersonationController::class, 'destroy'])
        ->name('impersonation.destroy');
    Route::post('/access-context', [AccessContextController::class, 'update'])
        ->name('access-context.update');
    Route::middleware('can:view-mailbox')->group(function () {
        Route::get('/email', [MailboxController::class, 'index'])->name('mailbox.index');
        Route::get('/email/unread', [MailboxController::class, 'unread'])
            ->middleware('throttle:60,1,mailbox-unread')
            ->name('mailbox.unread');
        Route::get('/email/attachment/{message}/{attachment}', [MailboxController::class, 'attachment'])
            ->middleware('throttle:60,1,mailbox-attachment')
            ->where(['message' => '[A-Za-z0-9\-_]+', 'attachment' => '[A-Za-z0-9\-_]+'])
            ->name('mailbox.attachment');
        Route::get('/email/messages/{message}', [MailboxController::class, 'showMessage'])
            ->middleware('throttle:120,1,mailbox-message')
            ->where(['message' => '[A-Za-z0-9\-_]+'])
            ->name('mailbox.message');
        Route::post('/email/sync', [MailboxController::class, 'sync'])
            ->middleware('throttle:20,1,mailbox-sync')
            ->name('mailbox.sync');
        Route::post('/email', [MailboxController::class, 'send'])
            ->middleware('throttle:20,1,mailbox-send')
            ->name('mailbox.send');
        Route::post('/email/drafts', [MailboxController::class, 'storeDraft'])
            ->middleware('throttle:30,1,mailbox-draft')
            ->name('mailbox.drafts.store');
        Route::patch('/email/state', [MailboxController::class, 'updateState'])
            ->middleware('throttle:60,1,mailbox-state')
            ->name('mailbox.state');
        Route::post('/email/state/all', [MailboxController::class, 'updateAllStates'])
            ->middleware('throttle:6,1,mailbox-state-all')
            ->name('mailbox.state.all');
        Route::post('/email/archive', [MailboxController::class, 'archive'])
            ->middleware('throttle:30,1,mailbox-archive')
            ->name('mailbox.archive');
        Route::put('/email/signature', [MailboxController::class, 'updateSignature'])
            ->name('mailbox.signature');
        Route::post('/email/header', [MailboxController::class, 'storeHeader'])
            ->name('mailbox.header');
        Route::delete('/email/header', [MailboxController::class, 'destroyHeader'])
            ->name('mailbox.header.destroy');
        Route::put('/email/header-size', [MailboxController::class, 'updateHeaderSize'])
            ->name('mailbox.header.size');
        Route::put('/email/footer', [MailboxController::class, 'updateFooter'])
            ->name('mailbox.footer');
        Route::put('/email/stationery', [MailboxController::class, 'updateStationery'])
            ->name('mailbox.stationery');
        Route::post('/email/templates', [MailboxController::class, 'storeTemplate'])
            ->middleware('throttle:20,1,mailbox-template')
            ->name('mailbox.templates.store');
        Route::post('/email/ai-draft', [MailboxAiDraftController::class, 'store'])
            ->middleware('throttle:8,1,mailbox-ai-draft')
            ->name('mailbox.ai-draft');
        Route::post('/email/ai-compose', [MailboxAiComposeController::class, 'store'])
            ->middleware('throttle:20,1,mailbox-ai-compose')
            ->name('mailbox.ai-compose');
        Route::post('/email/reply-check', [MailboxReplyAssistController::class, 'check'])
            ->middleware('throttle:8,1,mailbox-reply-check')
            ->name('mailbox.reply-check');
        Route::post('/email/reply-check/approve', [MailboxReplyAssistController::class, 'approve'])
            ->middleware('throttle:20,1,mailbox-reply-approve')
            ->name('mailbox.reply-check.approve');
        Route::post('/email/reply-check/template', [MailboxReplyAssistController::class, 'saveTemplate'])
            ->middleware('throttle:12,1,mailbox-reply-template')
            ->name('mailbox.reply-check.template');
        Route::get('/email/reply-watch', [MailboxReplyWatchController::class, 'poll'])
            ->middleware('throttle:20,1,mailbox-reply-watch')
            ->name('mailbox.reply-watch');
        Route::post('/email/reply-watch/approve', [MailboxReplyWatchController::class, 'approve'])
            ->middleware('throttle:20,1,mailbox-reply-watch-approve')
            ->name('mailbox.reply-watch.approve');
        Route::post('/email/reply-watch/draft', [MailboxReplyWatchController::class, 'saveDraft'])
            ->middleware('throttle:20,1,mailbox-reply-watch-draft')
            ->name('mailbox.reply-watch.draft');
        Route::post('/email/reply-watch/template', [MailboxReplyWatchController::class, 'saveTemplate'])
            ->middleware('throttle:12,1,mailbox-reply-watch-template')
            ->name('mailbox.reply-watch.template');
        Route::post('/email/reply-watch/apply-template', [MailboxReplyWatchController::class, 'applyTemplate'])
            ->middleware('throttle:20,1,mailbox-reply-watch-apply')
            ->name('mailbox.reply-watch.apply-template');
        Route::post('/email/reply-watch/skip', [MailboxReplyWatchController::class, 'skip'])
            ->middleware('throttle:30,1,mailbox-reply-watch-skip')
            ->name('mailbox.reply-watch.skip');
        Route::post('/email/reply-watch/snooze', [MailboxReplyWatchController::class, 'snooze'])
            ->middleware('throttle:30,1,mailbox-reply-watch-snooze')
            ->name('mailbox.reply-watch.snooze');
        Route::post('/email/reply-watch/block', [MailboxReplyWatchController::class, 'block'])
            ->middleware('throttle:30,1,mailbox-reply-watch-block')
            ->name('mailbox.reply-watch.block');
        Route::post('/email/recipients', [MailboxController::class, 'storeRecipient'])
            ->name('mailbox.recipients.store');
        Route::delete('/email/recipients/{recipient}', [MailboxController::class, 'destroyRecipient'])
            ->name('mailbox.recipients.destroy');
    });
    Route::middleware('can:use-internal-chat')->group(function () {
        Route::get('/internal-chat', [InternalChatController::class, 'index'])
            ->middleware('throttle:60,1,internal-chat-read')
            ->name('internal-chat.index');
        Route::get('/internal-chat/unread', [InternalChatController::class, 'unread'])
            ->middleware('throttle:60,1,internal-chat-unread')
            ->name('internal-chat.unread');
        Route::post('/internal-chat', [InternalChatController::class, 'store'])
            ->middleware('throttle:30,1,internal-chat-send')
            ->name('internal-chat.store');
        Route::post('/internal-chat/groups', [InternalChatController::class, 'storeGroup'])
            ->middleware('throttle:30,1,internal-chat-groups')
            ->name('internal-chat.groups.store');
        Route::post('/internal-chat/groups/{group}/members', [InternalChatController::class, 'addGroupMembers'])
            ->middleware('throttle:30,1,internal-chat-groups')
            ->name('internal-chat.groups.members');
        Route::delete('/internal-chat/groups/{group}/members', [InternalChatController::class, 'leaveGroup'])
            ->middleware('throttle:30,1,internal-chat-groups')
            ->name('internal-chat.groups.leave');
        Route::post('/internal-chat/typing', [InternalChatController::class, 'typing'])
            ->middleware('throttle:60,1,internal-chat-typing')
            ->name('internal-chat.typing');
        Route::post('/internal-chat/messages/{message}/react', [InternalChatController::class, 'react'])
            ->middleware('throttle:60,1,internal-chat-react')
            ->name('internal-chat.react');
        Route::post('/internal-chat/read', [InternalChatController::class, 'markRead'])
            ->middleware('throttle:60,1,internal-chat-read-state')
            ->name('internal-chat.read');
        Route::get('/internal-chat/files/{attachment}', [InternalChatController::class, 'file'])
            ->middleware('throttle:60,1,internal-chat-file')
            ->name('internal-chat.file');
    });
});

Route::middleware(['auth', 'prevent-back-history'])->group(function () {
    Route::post('/security-quiz/answers', [SecurityQuizController::class, 'answer'])
        ->middleware('throttle:30,1,security-quiz-answers')
        ->name('security-quiz.answers');
    Route::post('/security-quiz/refresher', [SecurityQuizController::class, 'refresher'])
        ->middleware('throttle:20,1,security-quiz-refresher')
        ->name('security-quiz.refresher');
    Route::post('/security-quiz/dismiss', [SecurityQuizController::class, 'dismiss'])
        ->middleware('throttle:20,1,security-quiz-dismiss')
        ->name('security-quiz.dismiss');
});

Route::middleware(['auth', 'prevent-back-history', 'can:manage-profile'])->group(function () {
    Route::post('/webauthn/register/options', [WebAuthnRegisterController::class, 'options'])->name('webauthn.register.options');
    Route::post('/webauthn/register', [WebAuthnRegisterController::class, 'register'])->name('webauthn.register');
    Route::delete('/webauthn/credentials/{credential}', [WebAuthnRegisterController::class, 'destroy'])->name('webauthn.destroy');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/two-factor/phone', [TwoFactorSettingsController::class, 'sendPhone'])
        ->middleware('throttle:6,1,profile-two-factor-phone')
        ->name('profile.two-factor.phone');
    Route::post('/profile/two-factor/phone/confirm', [TwoFactorSettingsController::class, 'confirmPhone'])
        ->middleware('throttle:10,1,profile-two-factor-phone-confirm')
        ->name('profile.two-factor.phone.confirm');
    Route::put('/profile/two-factor', [TwoFactorSettingsController::class, 'update'])
        ->name('profile.two-factor.update');
});

Route::middleware(['auth', 'prevent-back-history', 'can:view-contacts-directory'])
    ->prefix('contact-directory')
    ->name('contact-directory.')
    ->group(function () {
        Route::get('/my-day', [MyDayController::class, 'index'])->name('my-day.index');

        Route::prefix('contacts')->name('contacts.')->group(function () {
            Route::get('/', [ContactDirectoryController::class, 'index'])->name('index');
            Route::get('/create', [ContactDirectoryController::class, 'create'])->name('create')
                ->middleware('can:manage-contacts-directory');
            Route::get('/{contact}/edit', [ContactDirectoryController::class, 'edit'])->name('edit')
                ->middleware('can:manage-contacts-directory');
            Route::get('/{contact}', [ContactDirectoryController::class, 'show'])->name('show');
            Route::post('/', [ContactDirectoryController::class, 'store'])->name('store')
                ->middleware('can:manage-contacts-directory');
            Route::patch('/{contact}', [ContactDirectoryController::class, 'update'])->name('update')
                ->middleware('can:manage-contacts-directory');
            Route::get('/{contact}/email', [ContactEmailController::class, 'compose'])->name('email.compose');
            Route::post('/{contact}/email', [ContactEmailController::class, 'send'])->name('email.send')
                ->middleware('can:log-communications');
            Route::post('/{contact}/email/log', [ContactEmailController::class, 'logManual'])->name('email.log')
                ->middleware('can:log-communications');
            Route::post('/{contact}/activities', [ContactDirectoryController::class, 'logCommunication'])->name('activities.store')
                ->middleware('can:log-communications');
        });

        Route::post('/address-types', [AddressTypeController::class, 'store'])->name('address-types.store')
            ->middleware('can:manage-contacts-directory');
        Route::post('/contact-types', [ContactTypeController::class, 'store'])->name('contact-types.store')
            ->middleware('can:manage-contacts-directory');
        Route::post('/phone-labels', [PhoneLabelController::class, 'store'])->name('phone-labels.store')
            ->middleware('can:manage-contacts-directory');

        Route::post('/follow-up-task-options', [FollowUpTaskOptionController::class, 'store'])->name('task-options.store')
            ->middleware('can:manage-follow-ups');

        Route::prefix('companies')->name('companies.')->group(function () {
            Route::get('/', [ContactCompanyController::class, 'index'])->name('index');
            Route::get('/email-availability', [ContactCompanyController::class, 'emailAvailability'])->name('email-availability')
                ->middleware('can:manage-contacts-directory');
            Route::get('/create', [ContactCompanyController::class, 'create'])->name('create')
                ->middleware('can:manage-contacts-directory');
            Route::get('/{company}/edit', [ContactCompanyController::class, 'edit'])->name('edit')
                ->middleware('can:manage-contacts-directory');
            Route::get('/{company}', [ContactCompanyController::class, 'show'])->name('show');
            Route::post('/', [ContactCompanyController::class, 'store'])->name('store')
                ->middleware('can:manage-contacts-directory');
            Route::patch('/{company}', [ContactCompanyController::class, 'update'])->name('update')
                ->middleware('can:manage-contacts-directory');
        });

        Route::prefix('inquiries')->name('inquiries.')->group(function () {
            Route::get('/', [ContactDirectoryInquiryController::class, 'index'])->name('index');
            Route::get('/create', [ContactDirectoryInquiryController::class, 'create'])->name('create')
                ->middleware('can:manage-contacts-directory');
            Route::get('/{inquiry}/edit', [ContactDirectoryInquiryController::class, 'edit'])->name('edit')
                ->middleware('can:manage-contacts-directory');
            Route::get('/{inquiry}', [ContactDirectoryInquiryController::class, 'show'])->name('show');
            Route::post('/', [ContactDirectoryInquiryController::class, 'store'])->name('store')
                ->middleware('can:manage-contacts-directory');
            Route::patch('/{inquiry}', [ContactDirectoryInquiryController::class, 'update'])->name('update')
                ->middleware('can:manage-contacts-directory');
            Route::patch('/{inquiry}/waiting-on', [ContactDirectoryInquiryController::class, 'updateWaitingOn'])->name('waiting-on.update')
                ->middleware('can:manage-contacts-directory');
            Route::post('/{inquiry}/activities', [ContactDirectoryInquiryController::class, 'logCommunication'])->name('activities.store')
                ->middleware('can:log-communications');
            Route::post('/{inquiry}/quotes', [ContactDirectoryInquiryController::class, 'storeQuote'])->name('quotes.store')
                ->middleware('can:manage-price-requests');
            Route::post('/{inquiry}/follow-ups', [ContactDirectoryInquiryController::class, 'storeFollowUp'])->name('follow-ups.store')
                ->middleware('can:manage-follow-ups');
        });

        Route::prefix('follow-ups')->name('follow-ups.')->group(function () {
            Route::get('/', [FollowUpController::class, 'index'])->name('index');
            Route::get('/reminders/due', [FollowUpController::class, 'dueReminders'])->name('reminders.due')
                ->middleware('can:manage-follow-ups');
            Route::post('/{followUp}/reminder/dismiss', [FollowUpController::class, 'dismissReminder'])->name('reminders.dismiss')
                ->middleware('can:manage-follow-ups');
            Route::get('/create', [FollowUpController::class, 'create'])->name('create')
                ->middleware('can:manage-follow-ups');
            Route::get('/{followUp}/edit', [FollowUpController::class, 'edit'])->name('edit')
                ->middleware('can:manage-follow-ups');
            Route::get('/{followUp}', [FollowUpController::class, 'show'])->name('show');
            Route::patch('/{followUp}', [FollowUpController::class, 'update'])->name('update')
                ->middleware('can:manage-follow-ups');
            Route::post('/', [FollowUpController::class, 'store'])->name('store')
                ->middleware('can:manage-follow-ups');
            Route::post('/{followUp}/complete', [FollowUpController::class, 'complete'])->name('complete')
                ->middleware('can:manage-follow-ups');
            Route::post('/{followUp}/reschedule', [FollowUpController::class, 'reschedule'])->name('reschedule')
                ->middleware('can:manage-follow-ups');
            Route::post('/{followUp}/snooze', [FollowUpController::class, 'snooze'])->name('snooze')
                ->middleware('can:manage-follow-ups');
            Route::post('/{followUp}/cancel', [FollowUpController::class, 'cancel'])->name('cancel')
                ->middleware('can:manage-follow-ups');
        });

        Route::prefix('price-requests')->name('price-requests.')->group(function () {
            Route::get('/', [PriceRequestController::class, 'index'])->name('index');
            Route::get('/create', [PriceRequestController::class, 'create'])->name('create')
                ->middleware('can:manage-price-requests');
            Route::get('/{priceRequest}/edit', [PriceRequestController::class, 'edit'])->name('edit')
                ->middleware('can:manage-price-requests');
            Route::get('/{priceRequest}', [PriceRequestController::class, 'show'])->name('show');
            Route::get('/{priceRequest}/compare-quotes', [SupplierQuoteController::class, 'compare'])->name('compare-quotes');
            Route::post('/', [PriceRequestController::class, 'store'])->name('store')
                ->middleware('can:manage-price-requests');
            Route::patch('/{priceRequest}', [PriceRequestController::class, 'update'])->name('update')
                ->middleware('can:manage-price-requests');
            Route::post('/{priceRequest}/inquiries', [PriceRequestController::class, 'storeInquiry'])->name('inquiries.store')
                ->middleware('can:manage-contacts-directory');
            Route::post('/{priceRequest}/preferred-quote', [PriceRequestController::class, 'selectPreferredQuote'])->name('preferred-quote.store')
                ->middleware('can:manage-price-requests');
        });

        Route::prefix('email-templates')->name('email-templates.')->group(function () {
            Route::get('/', [EmailTemplateController::class, 'index'])->name('index');
            Route::post('/', [EmailTemplateController::class, 'store'])->name('store')
                ->middleware('can:manage-email-templates');
            Route::post('/import', [EmailTemplateController::class, 'import'])->name('import')
                ->middleware('can:manage-email-templates');
            Route::post('/ai-build', [EmailTemplateController::class, 'aiBuild'])->name('ai-build')
                ->middleware(['can:manage-email-templates', 'throttle:6,1,email-template-ai']);
            Route::post('/image', [EmailTemplateController::class, 'uploadImage'])->name('image')
                ->middleware('can:manage-email-templates');
            Route::patch('/{emailTemplate}', [EmailTemplateController::class, 'update'])->name('update')
                ->middleware('can:manage-email-templates');
            Route::delete('/{emailTemplate}', [EmailTemplateController::class, 'destroy'])->name('destroy')
                ->middleware('can:manage-email-templates');
            Route::post('/{emailTemplate}/preview', [EmailTemplateController::class, 'preview'])->name('preview')
                ->middleware('can:manage-email-templates');
        });
    });

Route::middleware(['auth'])->group(function () {
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::post('/push-subscriptions/test', [PushSubscriptionController::class, 'test'])->name('push-subscriptions.test');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
});

Route::middleware(['auth', 'prevent-back-history', 'can:manage-notifications'])
    ->prefix('notifications')
    ->name('notifications.')
    ->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('/{notification}', [NotificationController::class, 'show'])->name('show');
        Route::patch('/{notification}', [NotificationController::class, 'update'])->name('update');
        Route::delete('/{notification}', [NotificationController::class, 'destroy'])->name('destroy');
        Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::patch('/{notification}/status', [NotificationController::class, 'updateStatus'])->name('status');
        Route::post('/{notification}/send-email', [NotificationController::class, 'sendEmail'])->name('send-email');
    });

Route::middleware(['auth', 'prevent-back-history', 'can:manage-notifications'])
    ->prefix('administration')
    ->name('admin.')
    ->group(function () {
        Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
        Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
        Route::patch('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
    });

Route::middleware(['prevent-back-history', 'database-manager'])
    ->prefix('administration')
    ->name('admin.')
    ->group(function () {
        Route::get('/database', [DatabaseController::class, 'edit'])->name('database.edit');
        Route::post('/database/test', [DatabaseController::class, 'test'])->middleware('throttle:10,1,database-test')->name('database.test');
        Route::post('/database/preview', [DatabaseController::class, 'preview'])->middleware('throttle:10,1,database-preview')->name('database.preview');
        Route::post('/database/prepare', [DatabaseController::class, 'prepare'])->middleware('throttle:5,1,database-prepare')->name('database.prepare');
        Route::post('/database/use', [DatabaseController::class, 'use'])->middleware('throttle:10,1,database-use')->name('database.use');
        Route::get('/database/enter', [DatabaseController::class, 'enter'])->name('database.enter');
    });

Route::middleware(['auth', 'prevent-back-history'])
    ->prefix('administration')
    ->name('admin.')
    ->group(function () {
        Route::get('/search', QuickSearchController::class)->name('quick-search');
        Route::get('/search/guide', [QuickSearchController::class, 'guide'])
            ->middleware('throttle:20,1,quick-search-guide')
            ->name('quick-search.guide');
        Route::get('/record-corrections', [RecordCorrectionController::class, 'index'])
            ->middleware('can:correct-records')
            ->name('record-corrections.index');
        Route::patch('/record-corrections/{table}/{record}', [RecordCorrectionController::class, 'update'])
            ->middleware('can:correct-records')
            ->where('table', '[a-z_]+')
            ->whereNumber('record')
            ->name('record-corrections.update');

        Route::get('/company', [CompanyController::class, 'show'])
            ->middleware('can:view-company')
            ->name('company.show');
        Route::post('/company', [CompanyController::class, 'store'])
            ->middleware('can:create-company')
            ->name('company.store');
        Route::match(['post', 'patch'], '/company/{company}', [CompanyController::class, 'update'])
            ->middleware('can:update-company')
            ->name('company.update');
        Route::delete('/company/{company}', [CompanyController::class, 'destroy'])
            ->middleware('can:delete-company')
            ->name('company.destroy');

        Route::get('/users', [UserController::class, 'index'])
            ->middleware('can:view-users')
            ->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])
            ->middleware('can:create-users')
            ->name('users.create');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('can:create-users')
            ->name('users.store');
        Route::get('/users/email-availability', [UserController::class, 'emailAvailability'])
            ->name('users.email-availability');
        Route::post('/users/microsoft-credentials', [UserController::class, 'microsoftCredentials'])
            ->middleware('throttle:30,1,users-microsoft-credentials')
            ->name('users.microsoft-credentials');
        Route::post('/users/microsoft-connection-test', [UserController::class, 'testMicrosoftConnection'])
            ->middleware('throttle:10,1,users-microsoft-connection-test')
            ->name('users.microsoft-connection-test');
        Route::get('/microsoft-accounts', [MicrosoftAccountController::class, 'index'])
            ->name('microsoft-accounts.index');
        Route::get('/microsoft-accounts/create', [MicrosoftAccountController::class, 'create'])
            ->name('microsoft-accounts.create');
        Route::post('/microsoft-accounts', [MicrosoftAccountController::class, 'store'])
            ->name('microsoft-accounts.store');
        Route::get('/microsoft-accounts/{microsoftAccount}/edit', [MicrosoftAccountController::class, 'edit'])
            ->name('microsoft-accounts.edit');
        Route::patch('/microsoft-accounts/{microsoftAccount}', [MicrosoftAccountController::class, 'update'])
            ->name('microsoft-accounts.update');
        Route::delete('/microsoft-accounts/{microsoftAccount}', [MicrosoftAccountController::class, 'destroy'])
            ->name('microsoft-accounts.destroy');
        Route::post('/microsoft-accounts/{microsoftAccount}/test', [MicrosoftAccountController::class, 'test'])
            ->middleware('throttle:10,1,microsoft-accounts-test')
            ->name('microsoft-accounts.test');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])
            ->middleware('can:update-users')
            ->name('users.edit');
        Route::patch('/users/{user}/permissions', [UserController::class, 'updatePermissions'])
            ->middleware('can:update-users')
            ->name('users.permissions.update');
        Route::patch('/users/{user}', [UserController::class, 'update'])
            ->middleware('can:update-users')
            ->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->middleware('can:archive-users')
            ->name('users.destroy');
        Route::patch('/users/{user}/restore', [UserController::class, 'restore'])
            ->withTrashed()
            ->middleware('can:archive-users')
            ->name('users.restore');
        Route::post('/users/block-logs/{log}/notify', [UserController::class, 'notifyBlockLog'])
            ->middleware('can:update-users')
            ->name('users.block-logs.notify');
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])
            ->middleware('can:update-users')
            ->name('users.status');
        Route::post('/users/{user}/impersonate', [ImpersonationController::class, 'store'])
            ->name('users.impersonate');
        Route::get('/user-activities', [UserActivityController::class, 'index'])
            ->middleware('can:view-user-activity')
            ->name('user-activities.index');
        Route::get('/security-manuals', [SecurityManualController::class, 'index'])->middleware('can:view-security-manual')->name('security-manuals.index');
        Route::get('/security-manuals/create', [SecurityManualController::class, 'create'])->middleware('can:manage-security-manual')->name('security-manuals.create');
        Route::post('/security-manuals', [SecurityManualController::class, 'store'])->middleware('can:manage-security-manual')->name('security-manuals.store');
        Route::get('/security-manuals/{securityManual}', [SecurityManualController::class, 'show'])->middleware('can:view-security-manual')->name('security-manuals.show');
        Route::get('/security-manuals/{securityManual}/edit', [SecurityManualController::class, 'edit'])->middleware('can:manage-security-manual')->name('security-manuals.edit');
        Route::patch('/security-manuals/{securityManual}', [SecurityManualController::class, 'update'])->middleware('can:manage-security-manual')->name('security-manuals.update');
        Route::post('/security-manuals/{securityManual}/acknowledge', [SecurityManualController::class, 'acknowledge'])->middleware('can:view-security-manual')->name('security-manuals.acknowledge');
        Route::post('/security-reports', [SecurityManualController::class, 'storeReport'])->middleware('can:view-security-manual')->name('security-manuals.reports.store');
        Route::patch('/security-reports/{securityIncidentReport}', [SecurityManualController::class, 'updateReport'])->middleware('can:manage-security-manual')->name('security-incidents.update');
        Route::get('/security-quiz', [SecurityQuizReportController::class, 'index'])->middleware('can:view-security-manual')->name('security-quiz.index');
        Route::post('/security-quiz/{user}/reset', [SecurityQuizReportController::class, 'reset'])->middleware('can:manage-security-manual')->name('security-quiz.reset');
        Route::post('/proposal-emails', [ProposalEmailController::class, 'store'])->name('proposal-emails.store');
        Route::get('/osha-sections', [OshaSectionController::class, 'index'])->middleware('can:view-osha-sections')->name('osha-sections.index');
        Route::get('/osha-sections/create', [OshaSectionController::class, 'create'])->middleware('can:manage-osha-sections')->name('osha-sections.create');
        Route::post('/osha-sections', [OshaSectionController::class, 'store'])->middleware('can:manage-osha-sections')->name('osha-sections.store');
        Route::post('/osha-sections/categories', [OshaSectionController::class, 'storeCategory'])->middleware('can:manage-osha-sections')->name('osha-sections.categories.store');
        Route::get('/osha-sections/{oshaSection}', [OshaSectionController::class, 'show'])->middleware('can:view-osha-sections')->name('osha-sections.show');
        Route::get('/osha-sections/{oshaSection}/edit', [OshaSectionController::class, 'edit'])->middleware('can:manage-osha-sections')->name('osha-sections.edit');
        Route::patch('/osha-sections/{oshaSection}', [OshaSectionController::class, 'update'])->middleware('can:manage-osha-sections')->name('osha-sections.update');
        Route::delete('/osha-sections/{oshaSection}', [OshaSectionController::class, 'destroy'])->middleware('can:manage-osha-sections')->name('osha-sections.destroy');
        Route::post('/osha-sections/{oshaSection}/presentations', [OshaSectionController::class, 'storePresentation'])->middleware('can:view-osha-sections')->name('osha-sections.presentations.store');
        Route::get('/osha-meetings', [DailyOshaMeetingController::class, 'index'])->middleware('can:view-osha-sections')->name('osha-meetings.index');
        Route::get('/osha-meetings/create', [DailyOshaMeetingController::class, 'create'])->middleware('can:view-osha-sections')->name('osha-meetings.create');
        Route::get('/osha-meetings/crew', [DailyOshaMeetingController::class, 'crew'])->middleware('can:view-osha-sections')->name('osha-meetings.crew');
        Route::post('/osha-meetings', [DailyOshaMeetingController::class, 'store'])->middleware('can:view-osha-sections')->name('osha-meetings.store');
        Route::get('/osha-meetings/{dailyOshaMeeting}/attendees/{attendee}/signature', [DailyOshaMeetingController::class, 'signature'])
            ->middleware('can:view-osha-sections')
            ->scopeBindings()
            ->name('osha-meetings.signatures.show');
        Route::get('/osha-meetings/{dailyOshaMeeting}', [DailyOshaMeetingController::class, 'show'])->middleware('can:view-osha-sections')->name('osha-meetings.show');
        Route::get('/osha-meetings/{dailyOshaMeeting}/edit', [DailyOshaMeetingController::class, 'edit'])->middleware('can:view-osha-sections')->name('osha-meetings.edit');
        Route::patch('/osha-meetings/{dailyOshaMeeting}', [DailyOshaMeetingController::class, 'update'])->middleware('can:view-osha-sections')->name('osha-meetings.update');
        Route::delete('/osha-meetings/{dailyOshaMeeting}', [DailyOshaMeetingController::class, 'destroy'])->middleware('can:manage-osha-sections')->name('osha-meetings.destroy');
        Route::get('/daily-tasks', [DailyTaskController::class, 'index'])->middleware('can:view-daily-tasks')->name('daily-tasks.index');
        Route::post('/daily-task-titles', [DailyTaskTitleController::class, 'store'])->middleware('can:view-daily-tasks')->name('daily-task-titles.store');
        Route::post('/daily-tasks', [DailyTaskController::class, 'store'])->middleware('can:view-daily-tasks')->name('daily-tasks.store');
        Route::patch('/daily-tasks/{dailyTask}', [DailyTaskController::class, 'update'])->middleware('can:view-daily-tasks')->name('daily-tasks.update');
        Route::delete('/daily-tasks/{dailyTask}', [DailyTaskController::class, 'destroy'])->middleware('can:view-daily-tasks')->name('daily-tasks.destroy');
        Route::post('/daily-tasks/attendance/{schedule}', [DailyTaskController::class, 'attendance'])->middleware('can:view-daily-tasks')->name('daily-tasks.attendance');
        Route::post('/daily-tasks/{dailyTask}/complete', [DailyTaskController::class, 'complete'])->middleware('can:view-daily-tasks')->name('daily-tasks.complete');
        Route::post('/daily-tasks/{dailyTask}/progress', [DailyTaskController::class, 'progress'])->middleware('can:view-daily-tasks')->name('daily-tasks.progress');
        Route::get('/daily-task-photos/{photo}', [DailyTaskController::class, 'photo'])->middleware('can:view-daily-tasks')->name('daily-task-photos.show');
        Route::delete('/daily-task-photos/{photo}', [DailyTaskController::class, 'destroyPhoto'])->middleware('can:view-daily-tasks')->name('daily-task-photos.destroy');
        Route::get('/job-progress', [JobProgressController::class, 'index'])->name('job-progress.index');
        Route::get('/job-progress/quality-reports/{report}', [JobProgressController::class, 'report'])->name('job-progress.report');
        Route::post('/job-progress/quality-reports/{report}/assign', [JobProgressController::class, 'assignReport'])->name('job-progress.reports.assign');
        Route::get('/job-progress/{schedule}', [JobProgressController::class, 'show'])->name('job-progress.show');
        Route::post('/job-progress/{schedule}/attendance', [JobProgressController::class, 'setAttendance'])->name('job-progress.attendance');
        Route::post('/job-progress/{schedule}/crew/{employee}', [JobProgressController::class, 'updateCrew'])->name('job-progress.crew.update');
        Route::post('/job-progress/{schedule}/tasks/{dailyTask}/progress', [JobProgressController::class, 'updateTask'])->name('job-progress.tasks.update');
        Route::post('/job-progress/{schedule}/tasks/{dailyTask}/quality-reports', [JobProgressController::class, 'storeReport'])->name('job-progress.reports.store');
        Route::get('/project-control', [ProjectControlController::class, 'index'])->middleware('can:view-project-control')->name('project-control.index');
        Route::get('/project-control/export', [ProjectControlController::class, 'export'])->middleware('can:view-project-control')->name('project-control.export');
        Route::post('/project-control/import', [ProjectControlController::class, 'import'])->middleware('can:view-project-control')->name('project-control.import');
        Route::get('/project-control/reminders/due', [ProjectControlController::class, 'dueReminders'])->middleware('can:view-project-control')->name('project-control.reminders.due');
        Route::post('/project-control/reminders', [ProjectControlController::class, 'storeReminder'])->middleware('can:view-project-control')->name('project-control.reminders.store');
        Route::delete('/project-control/reminders/{reminder}', [ProjectControlController::class, 'destroyReminder'])->middleware('can:view-project-control')->name('project-control.reminders.destroy');
        Route::post('/project-control/reminders/{reminder}/dismiss', [ProjectControlController::class, 'dismissReminder'])->middleware('can:view-project-control')->name('project-control.reminders.dismiss');
        Route::post('/project-control/terms', [ProjectControlController::class, 'storeTerm'])->middleware('can:view-project-control')->name('project-control.terms.store');
        Route::get('/project-control/create', [ProjectControlController::class, 'create'])->middleware('can:view-project-control')->name('project-control.create');
        Route::post('/project-control', [ProjectControlController::class, 'store'])->middleware('can:view-project-control')->name('project-control.store');
        Route::get('/project-control/{projectControl}/openings/{opening}/takeoff', [ProjectControlController::class, 'openingTakeoff'])
            ->whereNumber('opening')
            ->middleware('can:view-project-control')->name('project-control.openings.takeoff');
        Route::get('/project-control/{projectControl}/edit', [ProjectControlController::class, 'edit'])->middleware('can:view-project-control')->name('project-control.edit');
        Route::patch('/project-control/{projectControl}', [ProjectControlController::class, 'update'])->middleware('can:view-project-control')->name('project-control.update');
        Route::post('/project-control/{projectControl}/create-project', [ProjectControlController::class, 'createProject'])->middleware('can:view-project-control')->name('project-control.create-project');
        Route::post('/project-control/{projectControl}/create-takeoff', [ProjectControlController::class, 'createTakeoff'])->middleware('can:view-project-control')->name('project-control.create-takeoff');
        Route::delete('/project-control/{projectControl}', [ProjectControlController::class, 'destroy'])->middleware('can:view-project-control')->name('project-control.destroy');

        Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('can:manage-expenses')->name('expenses.index');
        Route::get('/expenses/share', [ExpenseController::class, 'shareGroup'])->middleware('can:manage-expenses')->name('expenses.share');
        Route::post('/expenses/share', [ExpenseController::class, 'share'])->middleware('can:manage-expenses')->name('expenses.share.store');
        Route::get('/expenses/create', [ExpenseController::class, 'create'])->middleware('can:manage-expenses')->name('expenses.create');
        Route::post('/expenses/scan', [ExpenseController::class, 'scan'])->middleware('can:manage-expenses')->name('expenses.scan');
        Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('can:manage-expenses')->name('expenses.store');
        Route::get('/expenses/export', [ExpenseController::class, 'export'])->middleware('can:manage-expenses')->name('expenses.export');
        Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->middleware('can:manage-expenses')->name('expenses.edit');
        Route::post('/expenses/{expense}', [ExpenseController::class, 'update'])->middleware('can:manage-expenses')->name('expenses.update');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('can:manage-expenses')->name('expenses.destroy');
        Route::post('/expenses/{expense}/paid', [ExpenseController::class, 'markPaid'])->middleware('can:manage-expenses')->name('expenses.paid');
        Route::get('/expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->middleware('can:manage-expenses')->name('expenses.receipt');
        Route::post('/ai/draft', [AiDraftController::class, 'store'])
            ->middleware('throttle:12,1,ai-draft')
            ->name('ai.draft');
        Route::get('/document-settings', [DocumentSettingController::class, 'edit'])
            ->middleware('can:manage-print-layouts')->name('document-settings.edit');
        Route::get('/document-layouts/{document}', [DocumentSettingController::class, 'catalog'])
            ->name('document-layouts.catalog');
        Route::match(['post', 'patch'], '/document-settings', [DocumentSettingController::class, 'store'])
            ->middleware('can:manage-print-layouts')->name('document-settings.store');
        Route::post('/document-settings/import', [DocumentSettingController::class, 'importFile'])
            ->middleware('can:manage-print-layouts')->name('document-settings.import');
        Route::post('/document-settings/images', [DocumentSettingController::class, 'uploadImage'])
            ->middleware('can:manage-print-layouts')->name('document-settings.images');
        Route::post('/document-settings/pdf-fonts', [DocumentSettingController::class, 'uploadPdfFont'])
            ->middleware('can:manage-print-layouts')->name('document-settings.pdf-fonts');
        Route::match(['post', 'patch'], '/document-settings/{layout}', [DocumentSettingController::class, 'update'])
            ->middleware('can:manage-print-layouts')->name('document-settings.update');
        Route::delete('/document-settings/{layout}', [DocumentSettingController::class, 'destroy'])
            ->middleware('can:manage-print-layouts')->name('document-settings.destroy');

        Route::get('/account', [AccountController::class, 'edit'])
            ->name('account.edit');
        Route::patch('/account', [AccountController::class, 'update'])
            ->name('account.update');

        Route::get('/signature', [SignatureController::class, 'edit'])
            ->name('signature.edit');
        Route::patch('/signature', [SignatureController::class, 'update'])
            ->name('signature.update');
        Route::delete('/signature', [SignatureController::class, 'destroy'])
            ->name('signature.destroy');

        Route::get('/contractors', [ContractorController::class, 'index'])
            ->middleware('can:view-contractors')
            ->name('contractors.index');
        Route::get('/contractors/create', [ContractorController::class, 'create'])
            ->middleware('can:create-contractors')
            ->name('contractors.create');
        Route::post('/contractors', [ContractorController::class, 'store'])
            ->name('contractors.store');
        Route::post('/contractors/inline', [ContractorController::class, 'storeInline'])
            ->name('contractors.inline');
        Route::post('/contractors/{contractor}/contacts', [ContractorController::class, 'storeContact'])
            ->name('contractors.contacts.store');
        Route::get('/contractors/{contractor}/edit', [ContractorController::class, 'edit'])
            ->middleware('can:update-contractors')
            ->name('contractors.edit');
        Route::patch('/contractors/{contractor}', [ContractorController::class, 'update'])
            ->middleware('can:update-contractors')
            ->name('contractors.update');
        Route::delete('/contractors/{contractor}', [ContractorController::class, 'destroy'])
            ->middleware('can:delete-contractors')
            ->name('contractors.destroy');
        Route::get('/contractor-contacts/availability', [ContractorController::class, 'contactAvailability'])
            ->name('contractor-contacts.availability');

        Route::get('/system-updates/latest', [SystemUpdateController::class, 'latest'])->name('system-updates.latest');
        Route::get('/system-updates', [SystemUpdateController::class, 'index'])->middleware('can:view-system-updates')->name('system-updates.index');
        Route::post('/system-updates', [SystemUpdateController::class, 'store'])->middleware('can:view-system-updates')->name('system-updates.store');
        Route::post('/system-updates/share', [SystemUpdateController::class, 'share'])->middleware('can:view-system-updates')->name('system-updates.share');
        Route::delete('/system-updates/{systemUpdate}', [SystemUpdateController::class, 'destroy'])->middleware('can:view-system-updates')->name('system-updates.destroy');

        Route::get('/my-schedule', [MyScheduleController::class, 'index'])
            ->middleware('can:view-my-schedule')
            ->name('my-schedule.index');

        Route::get('/employees/schedules', [EmployeeWorkScheduleController::class, 'index'])
            ->middleware(['can:view-employees', 'can:view-work-schedule'])
            ->name('employee-schedules.index');
        Route::get('/employees/schedules/rates/{employee}', [EmployeeWorkScheduleController::class, 'rates'])
            ->middleware('can:view-employees')
            ->name('employee-schedules.rates');
        Route::get('/employees/schedules/create', [EmployeeWorkScheduleController::class, 'create'])
            ->middleware('can:create-employees')
            ->name('employee-schedules.create');
        Route::post('/employees/schedules', [EmployeeWorkScheduleController::class, 'store'])
            ->middleware('can:create-employees')
            ->name('employee-schedules.store');
        Route::get('/employees/schedules/{schedule}/edit', [EmployeeWorkScheduleController::class, 'edit'])
            ->middleware('can:update-employees')
            ->name('employee-schedules.edit');
        Route::patch('/employees/schedules/{schedule}', [EmployeeWorkScheduleController::class, 'update'])
            ->middleware('can:update-employees')
            ->name('employee-schedules.update');
        Route::patch('/employees/schedules/{schedule}/role', [EmployeeWorkScheduleController::class, 'changeRole'])
            ->middleware('can:update-employees')
            ->name('employee-schedules.role');
        Route::delete('/employees/schedules/{schedule}', [EmployeeWorkScheduleController::class, 'destroy'])
            ->middleware('can:delete-employees')
            ->name('employee-schedules.destroy');

        Route::get('/employees/attendance', [EmployeeAttendanceController::class, 'index'])
            ->middleware(['can:view-employees', 'can:view-attendance'])
            ->name('employee-attendance.index');
        Route::get('/employees/attendance/create', [EmployeeAttendanceController::class, 'create'])
            ->middleware('can:create-employees')
            ->name('employee-attendance.create');
        Route::get('/employees/attendance/existing', [EmployeeAttendanceController::class, 'existing'])
            ->middleware('can:create-employees')
            ->name('employee-attendance.existing');
        Route::post('/employees/attendance', [EmployeeAttendanceController::class, 'store'])
            ->middleware('can:create-employees')
            ->name('employee-attendance.store');
        Route::get('/employees/attendance/bulk', [EmployeeAttendanceController::class, 'bulkCreate'])
            ->middleware('can:create-employees')
            ->name('employee-attendance.bulk');
        Route::post('/employees/attendance/bulk', [EmployeeAttendanceController::class, 'bulkStore'])
            ->middleware('can:create-employees')
            ->name('employee-attendance.bulk.store');
        Route::get('/employees/attendance/{attendanceWeek}/edit', [EmployeeAttendanceController::class, 'edit'])
            ->middleware('can:update-employees')
            ->name('employee-attendance.edit');
        Route::patch('/employees/attendance/{attendanceWeek}', [EmployeeAttendanceController::class, 'update'])
            ->middleware('can:update-employees')
            ->name('employee-attendance.update');
        Route::delete('/employees/attendance/{attendanceWeek}', [EmployeeAttendanceController::class, 'destroy'])
            ->middleware('can:delete-employees')
            ->name('employee-attendance.destroy');

        Route::get('/employees/email-availability', [EmployeeController::class, 'emailAvailability'])
            ->name('employees.email-availability');
        Route::get('/employees', [EmployeeController::class, 'index'])
            ->middleware('can:view-employees')
            ->name('employees.index');
        Route::get('/employees/version', [EmployeeController::class, 'version'])
            ->middleware('can:view-employees')
            ->name('employees.version');
        Route::get('/employees/create', [EmployeeController::class, 'create'])
            ->middleware('can:create-employees')
            ->name('employees.create');
        Route::post('/employees', [EmployeeController::class, 'store'])
            ->middleware('can:create-employees')
            ->name('employees.store');
        Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])
            ->middleware('can:update-employees')
            ->name('employees.edit');
        Route::patch('/employees/{employee}', [EmployeeController::class, 'update'])
            ->middleware('can:update-employees')
            ->name('employees.update');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])
            ->middleware('can:delete-employees')
            ->name('employees.destroy');
        Route::post('/job-titles', [JobTitleController::class, 'store'])
            ->name('job-titles.store');
        Route::post('/professions', [ProfessionController::class, 'store'])
            ->name('professions.store');
        Route::post('/languages', [LanguageController::class, 'store'])
            ->name('languages.store');
        Route::get('/skills/version', [SkillController::class, 'version'])
            ->name('skills.version');
        Route::post('/skills', [SkillController::class, 'store'])
            ->name('skills.store');
        Route::post('/certifications', [CertificationController::class, 'store'])
            ->name('certifications.store');
        Route::patch('/certifications/{certification}', [CertificationController::class, 'update'])
            ->name('certifications.update');

        Route::get('/bids', [BidController::class, 'index'])
            ->middleware('can:view-bids')
            ->name('bids.index');
        Route::get('/bids/version', [BidController::class, 'version'])
            ->middleware('can:view-bids')
            ->name('bids.version');
        Route::get('/bids/create', [BidController::class, 'create'])
            ->middleware('can:create-bids')
            ->name('bids.create');
        Route::post('/bids', [BidController::class, 'store'])
            ->middleware('can:create-bids')
            ->name('bids.store');
        Route::get('/bids/print', [BidController::class, 'printList'])
            ->middleware('can:view-bids')
            ->name('bids.list.print');
        Route::get('/bids/export/pdf', [BidController::class, 'exportListPdf'])
            ->middleware('can:view-bids')
            ->name('bids.list.export.pdf');
        Route::get('/bids/export/word', [BidController::class, 'exportListWord'])
            ->middleware('can:view-bids')
            ->name('bids.list.export.word');
        Route::get('/bids/{bid}', [BidController::class, 'show'])
            ->middleware('can:view-bids')
            ->name('bids.show');
        Route::get('/bids/{bid}/print', [BidController::class, 'print'])
            ->middleware('can:view-bids')
            ->name('bids.print');
        Route::get('/bids/{bid}/export/pdf', [BidController::class, 'exportPdf'])
            ->middleware('can:view-bids')
            ->name('bids.export.pdf');
        Route::get('/bids/{bid}/export/word', [BidController::class, 'exportWord'])
            ->middleware('can:view-bids')
            ->name('bids.export.word');
        Route::get('/bids/{bid}/edit', [BidController::class, 'edit'])
            ->middleware('can:update-bids')
            ->name('bids.edit');
        Route::patch('/bids/{bid}', [BidController::class, 'update'])
            ->middleware('can:update-bids')
            ->name('bids.update');
        Route::patch('/bids/{bid}/autosave', [BidController::class, 'autosave'])
            ->middleware('can:update-bids')
            ->name('bids.autosave');
        Route::delete('/bids/{bid}', [BidController::class, 'destroy'])
            ->middleware('can:delete-bids')
            ->name('bids.destroy');
        Route::post('/bid-stage-types', [BidCatalogController::class, 'storeStageType'])
            ->name('bid-stage-types.store');
        Route::post('/bid-scopes', [BidCatalogController::class, 'storeScope'])
            ->name('bid-scopes.store');
        Route::post('/bid-pricing-statuses', [BidCatalogController::class, 'storePricingStatus'])
            ->name('bid-pricing-statuses.store');
        Route::post('/pre-bids', [BidCatalogController::class, 'storePreBid'])
            ->name('pre-bids.store');
        Route::delete('/pre-bids/{preBid}', [BidCatalogController::class, 'destroyPreBid'])
            ->name('pre-bids.destroy');
        Route::post('/bid-text-templates', [BidCatalogController::class, 'storeTextTemplate'])
            ->name('bid-text-templates.store');
        Route::post('/bid-text-templates/import', [BidCatalogController::class, 'importTextTemplate'])
            ->name('bid-text-templates.import');
        Route::patch('/bid-text-templates/{bidTextTemplate}', [BidCatalogController::class, 'updateTextTemplate'])
            ->name('bid-text-templates.update');
        Route::delete('/bid-text-templates/{bidTextTemplate}', [BidCatalogController::class, 'destroyTextTemplate'])
            ->name('bid-text-templates.destroy');
        Route::post('/bid-text-fields', [BidCatalogController::class, 'storeTextField'])
            ->name('bid-text-fields.store');

        Route::get('/quotations', [QuotationController::class, 'index'])
            ->middleware('can:view-quotations')
            ->name('quotations.index');
        Route::get('/quotations/version', [QuotationController::class, 'version'])
            ->middleware('can:view-quotations')
            ->name('quotations.version');
        Route::get('/quotations/create', [QuotationController::class, 'create'])
            ->middleware('can:create-quotations')
            ->name('quotations.create');
        Route::post('/quotations', [QuotationController::class, 'store'])
            ->middleware('can:create-quotations')
            ->name('quotations.store');
        Route::post('/quotation-titles', [QuotationController::class, 'storeTitle'])
            ->name('quotation-titles.store');
        Route::post('/quotation-revision-statuses', [QuotationController::class, 'storeRevisionStatus'])
            ->name('quotation-revision-statuses.store');
        Route::post('/quotation-revision-titles', [QuotationController::class, 'storeRevisionTitle'])
            ->name('quotation-revision-titles.store');
        Route::post('/quotation-revisions/{revision:uuid}/respond', [QuotationRevisionAssignmentController::class, 'respond'])
            ->name('quotation-revisions.respond');
        Route::post('/quotation-fields', [QuotationController::class, 'storeField'])
            ->name('quotation-fields.store');
        // Access is checked in the controller so assigned revision reviewers can open it.
        Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])
            ->name('quotations.show');
        Route::get('/quotations/{quotation}/print', [QuotationController::class, 'print'])
            ->middleware('can:view-quotations')
            ->name('quotations.print');
        Route::get('/quotations/{quotation}/export/pdf', [QuotationController::class, 'exportPdf'])
            ->middleware('can:view-quotations')
            ->name('quotations.export.pdf');
        Route::get('/quotations/{quotation}/export/word', [QuotationController::class, 'exportWord'])
            ->middleware('can:view-quotations')
            ->name('quotations.export.word');
        Route::post('/quotations/{quotation}/convert-to-bid', [QuotationController::class, 'convertToBid'])
            ->middleware('can:create-bids')
            ->name('quotations.convert-to-bid');
        Route::post('/quotations/{quotation}/revisions/{revision}/review-email', [QuotationController::class, 'sendRevisionReview'])
            ->middleware(['can:update-quotations', 'throttle:6,1,quotation-review-email'])
            ->scopeBindings()
            ->name('quotations.revisions.review-email');
        Route::get('/quotations/{quotation}/edit', [QuotationController::class, 'edit'])
            ->middleware('can:update-quotations')
            ->name('quotations.edit');
        Route::patch('/quotations/{quotation}', [QuotationController::class, 'update'])
            ->middleware('can:update-quotations')
            ->name('quotations.update');
        Route::patch('/quotations/{quotation}/autosave', [QuotationController::class, 'autosave'])
            ->middleware('can:update-quotations')
            ->name('quotations.autosave');
        Route::delete('/quotations/{quotation}', [QuotationController::class, 'destroy'])
            ->middleware('can:delete-quotations')
            ->name('quotations.destroy');

        Route::get('/takeoffs', [TakeoffController::class, 'index'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.index');
        Route::get('/takeoffs/create', [TakeoffController::class, 'create'])
            ->middleware('can:create-takeoffs')
            ->name('takeoffs.create');
        Route::post('/takeoffs', [TakeoffController::class, 'store'])
            ->middleware('can:create-takeoffs')
            ->name('takeoffs.store');
        Route::get('/takeoffs/product-search', [TakeoffController::class, 'products'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.products');
        Route::post('/takeoffs/door-types', [TakeoffController::class, 'storeDoorType'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.door-types.store');
        Route::post('/takeoffs/opening-categories', [TakeoffController::class, 'storeOpeningCategory'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.opening-categories.store');
        Route::post('/takeoffs/opening-types', [TakeoffController::class, 'storeOpeningType'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.opening-types.store');
        Route::get('/takeoffs/import-template', [TakeoffController::class, 'importTemplate'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.import-template');
        Route::get('/takeoffs/{takeoff}', [TakeoffController::class, 'show'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.show');
        Route::get('/takeoffs/{takeoff}/analysis', [AnalysisDashboardController::class, 'show'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.analysis');
        Route::post('/takeoffs/{takeoff}/analysis/openings', [ConstructionAnalysisController::class, 'addOpenings'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.analysis.openings.store');
        Route::get('/takeoffs/{takeoff}/analysis/export.csv', [AnalysisDashboardController::class, 'csv'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.analysis.csv');
        Route::get('/takeoffs/{takeoff}/analysis/export.xls', [AnalysisDashboardController::class, 'excel'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.analysis.excel');
        Route::get('/takeoffs/{takeoff}/analysis/report', [AnalysisDashboardController::class, 'report'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.analysis.report');
        Route::get('/takeoffs/{takeoff}/rfq', [ManufacturerRfqController::class, 'show'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.rfq');
        Route::post('/takeoffs/{takeoff}/rfq', [ManufacturerRfqController::class, 'store'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.rfq.store');
        Route::patch('/takeoffs/{takeoff}/rfq-packages/{package}', [ManufacturerRfqController::class, 'updatePackage'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.rfq-packages.update');
        Route::patch('/takeoffs/{takeoff}/rfq-lines/{line}', [ManufacturerRfqController::class, 'updateLine'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.rfq-lines.update');
        Route::get('/takeoffs/{takeoff}/rfq-packages/{package}/pdf', [ManufacturerRfqController::class, 'pdf'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.rfq.pdf');
        Route::post('/takeoffs/{takeoff}/rfq-packages/{package}/quotation', [ManufacturerRfqController::class, 'quotation'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.rfq.quotation');
        Route::get('/takeoffs/{takeoff}/quote-request', [TakeoffQuoteRequestController::class, 'show'])
            ->middleware(['can:update-takeoffs', 'can:view-contacts-directory'])
            ->name('takeoffs.quote-request.show');
        Route::post('/takeoffs/{takeoff}/quote-request', [TakeoffQuoteRequestController::class, 'store'])
            ->middleware(['can:update-takeoffs', 'can:view-contacts-directory'])
            ->name('takeoffs.quote-request.store');
        Route::patch('/takeoffs/{takeoff}', [TakeoffController::class, 'update'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.update');
        Route::delete('/takeoffs/{takeoff}', [TakeoffController::class, 'destroy'])
            ->middleware('can:delete-takeoffs')
            ->name('takeoffs.destroy');
        Route::get('/takeoffs/{takeoff}/export', [TakeoffController::class, 'export'])
            ->middleware('can:export-takeoffs')
            ->name('takeoffs.export');
        Route::post('/takeoffs/{takeoff}/import/preview', [TakeoffController::class, 'importPreview'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.import.preview');
        Route::post('/takeoffs/{takeoff}/import', [TakeoffController::class, 'import'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.import');
        Route::post('/takeoffs/{takeoff}/convert/preview', [TakeoffController::class, 'previewConversion'])
            ->middleware('can:convert-takeoffs')
            ->name('takeoffs.convert.preview');
        Route::post('/takeoffs/{takeoff}/convert', [TakeoffController::class, 'convert'])
            ->middleware('can:convert-takeoffs')
            ->name('takeoffs.convert');
        Route::post('/takeoffs/{takeoff}/documents', [TakeoffWorkspaceController::class, 'storeDocument'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.documents.store');
        Route::post('/takeoffs/{takeoff}/documents/{document}/analysis', [ConstructionAnalysisController::class, 'store'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.analysis.store');
        Route::get('/takeoffs/{takeoff}/documents/{document}/analysis', [ConstructionAnalysisController::class, 'show'])
            ->middleware('can:view-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.analysis.show');
        Route::patch('/takeoffs/{takeoff}/extracted-items', [ConstructionAnalysisController::class, 'verifyMany'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.extracted-items.verify-many');
        Route::patch('/takeoffs/{takeoff}/extracted-items/{item}', [ConstructionAnalysisController::class, 'verify'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.extracted-items.verify');
        Route::put('/takeoffs/{takeoff}/extracted-items/{item}', [ConstructionAnalysisController::class, 'update'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.extracted-items.update');
        Route::post('/takeoffs/{takeoff}/documents/{document}/inventory', [ConstructionAnalysisController::class, 'save'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.inventory.save');
        Route::get('/takeoffs/{takeoff}/cross-reference', [DrawingCrossReferenceController::class, 'show'])
            ->middleware('can:view-takeoffs')
            ->name('takeoffs.cross-reference.show');
        Route::post('/takeoffs/{takeoff}/cross-reference', [DrawingCrossReferenceController::class, 'store'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.cross-reference.store');
        Route::patch('/takeoffs/{takeoff}/cross-discrepancies/{discrepancy}', [DrawingCrossReferenceController::class, 'update'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.cross-discrepancies.update');
        Route::post('/takeoffs/{takeoff}/documents/{document}/scan', [TakeoffWorkspaceController::class, 'scanDocument'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.scan');
        Route::get('/takeoffs/{takeoff}/documents/{document}/scan-progress/{progress}', [TakeoffWorkspaceController::class, 'scanProgress'])
            ->middleware('can:view-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.scan-progress');
        Route::post('/takeoffs/{takeoff}/documents/{document}/proposals/confirm', [TakeoffWorkspaceController::class, 'confirmProposal'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.proposals.confirm');
        Route::post('/takeoffs/{takeoff}/documents/{document}/proposals/dismiss', [TakeoffWorkspaceController::class, 'dismissProposal'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.proposals.dismiss');
        Route::patch('/takeoffs/{takeoff}/documents/{document}', [TakeoffWorkspaceController::class, 'updateDocument'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.update');
        Route::patch('/takeoffs/{takeoff}/documents/{document}/rotation', [TakeoffWorkspaceController::class, 'updateRotation'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.rotation');
        Route::post('/takeoffs/{takeoff}/markups', [TakeoffWorkspaceController::class, 'storeMarkup'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.markups.store');
        Route::delete('/takeoffs/{takeoff}/markups/{markup}', [TakeoffWorkspaceController::class, 'destroyMarkup'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.markups.destroy');
        Route::post('/takeoffs/{takeoff}/sections/read', [TakeoffWorkspaceController::class, 'readSection'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.sections.read');
        Route::post('/takeoffs/{takeoff}/sections', [TakeoffWorkspaceController::class, 'storeSection'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.sections.store');
        Route::patch('/takeoffs/{takeoff}/sections/{section}', [TakeoffWorkspaceController::class, 'updateSection'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.sections.update');
        Route::delete('/takeoffs/{takeoff}/sections/{section}', [TakeoffWorkspaceController::class, 'destroySection'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.sections.destroy');
        Route::post('/takeoffs/{takeoff}/sections/{section}/openings', [TakeoffWorkspaceController::class, 'openingsFromSection'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.sections.openings');
        Route::post('/takeoffs/{takeoff}/openings/from-text', [TakeoffWorkspaceController::class, 'openingsFromText'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.openings.from-text');
        Route::post('/takeoffs/{takeoff}/openings/forget', [TakeoffWorkspaceController::class, 'forgetOpenings'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.openings.forget');
        Route::delete('/takeoffs/{takeoff}/documents/{document}', [TakeoffWorkspaceController::class, 'destroyDocument'])
            ->middleware('can:update-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.destroy');
        Route::post('/takeoffs/{takeoff}/documents/{document}/detections', [DrawingDetectionController::class, 'store'])
            ->middleware('can:view-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.detections');
        Route::get('/takeoffs/{takeoff}/documents/{document}', [TakeoffWorkspaceController::class, 'showDocument'])
            ->middleware('can:view-takeoffs')
            ->scopeBindings()
            ->name('takeoffs.documents.show');
        Route::post('/takeoffs/{takeoff}/counts', [TakeoffWorkspaceController::class, 'storeCount'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.counts.store');
        Route::post('/takeoffs/{takeoff}/openings', [TakeoffWorkspaceController::class, 'storeOpening'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.openings.store');
        Route::patch('/takeoffs/{takeoff}/openings/{opening}', [TakeoffWorkspaceController::class, 'updateOpening'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.openings.update');
        Route::post('/takeoffs/{takeoff}/openings/{opening}/quotation', [TakeoffWorkspaceController::class, 'decideQuotation'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.openings.quotation');
        Route::patch('/takeoffs/{takeoff}/spec-fields', [TakeoffWorkspaceController::class, 'updateSpecFields'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.spec-fields.update');
        Route::patch('/takeoffs/{takeoff}/openings/{opening}/callout', [TakeoffWorkspaceController::class, 'updateCallout'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.openings.callout');
        Route::delete('/takeoffs/{takeoff}/openings/{opening}', [TakeoffWorkspaceController::class, 'destroyOpening'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.openings.destroy');
        Route::post('/takeoffs/{takeoff}/openings/{opening}/markers', [TakeoffWorkspaceController::class, 'storeMarker'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.markers.store');
        Route::patch('/takeoffs/{takeoff}/markers/{marker}', [TakeoffWorkspaceController::class, 'updateMarker'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.markers.update');
        Route::delete('/takeoffs/{takeoff}/markers/{marker}', [TakeoffWorkspaceController::class, 'destroyMarker'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.markers.destroy');
        Route::post('/takeoffs/{takeoff}/openings/{opening}/references', [TakeoffWorkspaceController::class, 'storeReference'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.references.store');
        Route::delete('/takeoffs/{takeoff}/references/{reference}', [TakeoffWorkspaceController::class, 'destroyReference'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.references.destroy');
        Route::post('/takeoffs/{takeoff}/groups', [TakeoffWorkspaceController::class, 'storeGroup'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.groups.store');
        Route::delete('/takeoffs/{takeoff}/groups/{group}', [TakeoffWorkspaceController::class, 'destroyGroup'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.groups.destroy');
        Route::post('/takeoffs/{takeoff}/groups/auto', [TakeoffWorkspaceController::class, 'autoGroup'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.groups.auto');
        Route::post('/takeoffs/{takeoff}/costs', [TakeoffWorkspaceController::class, 'storeCost'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.costs.store');
        Route::patch('/takeoffs/{takeoff}/costs/{cost}', [TakeoffWorkspaceController::class, 'updateCost'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.costs.update');
        Route::delete('/takeoffs/{takeoff}/costs/{cost}', [TakeoffWorkspaceController::class, 'destroyCost'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.costs.destroy');
        Route::post('/takeoffs/{takeoff}/openings/{opening}/inclusions', [TakeoffWorkspaceController::class, 'storeInclusion'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.inclusions.store');
        Route::patch('/takeoffs/{takeoff}/openings/{opening}/inclusions/{inclusion}', [TakeoffWorkspaceController::class, 'updateInclusion'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.inclusions.update');
        Route::delete('/takeoffs/{takeoff}/openings/{opening}/inclusions/{inclusion}', [TakeoffWorkspaceController::class, 'destroyInclusion'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.inclusions.destroy');
        Route::post('/takeoffs/{takeoff}/supplier-quotes', [TakeoffWorkspaceController::class, 'storeQuote'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.quotes.store');
        Route::post('/takeoffs/{takeoff}/supplier-quotes/{quote}/update', [TakeoffWorkspaceController::class, 'updateQuote'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.quotes.update');
        Route::delete('/takeoffs/{takeoff}/supplier-quotes/{quote}', [TakeoffWorkspaceController::class, 'destroyQuote'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.quotes.destroy');
        Route::post('/takeoffs/{takeoff}/supplier-quotes/{quote}/revise', [TakeoffWorkspaceController::class, 'reviseQuote'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.quotes.revise');
        Route::post('/takeoffs/{takeoff}/supplier-quotes/{quote}/accept', [TakeoffWorkspaceController::class, 'acceptQuote'])
            ->middleware('can:view-takeoff-pricing')
            ->name('takeoffs.quotes.accept');
        Route::get('/takeoffs/{takeoff}/supplier-quotes/{quote}', [TakeoffWorkspaceController::class, 'showQuote'])
            ->middleware('can:view-takeoff-pricing')
            ->scopeBindings()
            ->name('takeoffs.quotes.show');
        Route::post('/takeoffs/{takeoff}/templates', [TakeoffWorkspaceController::class, 'storeTemplate'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.templates.store');
        Route::post('/takeoffs/{takeoff}/openings/{opening}/template', [TakeoffWorkspaceController::class, 'applyTemplate'])
            ->middleware('can:update-takeoffs')
            ->name('takeoffs.templates.apply');

        Route::get('/supplier-quotations', [SupplierQuotationController::class, 'index'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.index');
        Route::get('/supplier-quotations/create', [SupplierQuotationController::class, 'create'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.create');
        Route::post('/supplier-quotations', [SupplierQuotationController::class, 'store'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.store');
        Route::post('/supplier-quotations/request', [SupplierQuotationController::class, 'requestEmail'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.request');
        Route::post('/supplier-quotations/send', [SupplierQuotationController::class, 'sendRequest'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.send');
        Route::post('/supplier-quotations/email-templates', [SupplierQuotationController::class, 'storeEmailTemplate'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.email-templates.store');
        Route::patch('/supplier-quotations/email-templates/{emailTemplate}', [SupplierQuotationController::class, 'updateEmailTemplate'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.email-templates.update');
        Route::delete('/supplier-quotations/email-templates/{emailTemplate}', [SupplierQuotationController::class, 'destroyEmailTemplate'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.email-templates.destroy');
        Route::post('/supplier-quotations/suppliers', [SupplierQuotationController::class, 'storeSupplier'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.suppliers.store');
        Route::post('/supplier-quotations/suppliers/{contact}/manufacturer', [SupplierQuotationController::class, 'linkManufacturer'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.suppliers.manufacturer');
        Route::post('/supplier-quotations/manufacturers', [SupplierQuotationController::class, 'storeManufacturer'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.manufacturers.store');
        Route::post('/supplier-quotations/products', [SupplierQuotationController::class, 'storeProduct'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.products.store');
        Route::post('/supplier-quotations/read-pdf', [SupplierQuotationController::class, 'readPdf'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.read-pdf');
        Route::delete('/supplier-quotations/{supplierQuotation}/addendum-links/{addendumQuotationLink}', [SupplierQuotationController::class, 'destroyAddendumLink'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.addendum-links.destroy');
        Route::get('/supplier-quotations/{supplierQuotation}/edit', [SupplierQuotationController::class, 'edit'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.edit');
        Route::post('/supplier-quotations/{supplierQuotation}/update', [SupplierQuotationController::class, 'update'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.update');
        Route::post('/supplier-quotations/{supplierQuotation}/email', [SupplierQuotationController::class, 'emailSales'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.email');
        Route::delete('/supplier-quotations/{supplierQuotation}', [SupplierQuotationController::class, 'destroy'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.destroy');
        Route::get('/supplier-quotations/{supplierQuotation}/file', [SupplierQuotationController::class, 'file'])
            ->middleware('can:view-takeoff-pricing')
            ->name('supplier-quotations.file');

        Route::get('/sam-gov/opportunities', [SamGovOpportunityController::class, 'index'])
            ->middleware('can:view-government-opportunities')
            ->name('sam-gov.opportunities.index');
        Route::get('/sam-gov/opportunities/search', [SamGovOpportunityController::class, 'search'])
            ->middleware('can:view-government-opportunities')
            ->name('sam-gov.opportunities.search');
        Route::post('/sam-gov/opportunities/sync', [SamGovOpportunityController::class, 'sync'])
            ->middleware('can:view-government-opportunities')
            ->name('sam-gov.opportunities.sync');
        Route::post('/sam-gov/opportunities/{samGovOpportunity}/description', [SamGovOpportunityController::class, 'description'])
            ->middleware('can:view-government-opportunities')
            ->name('sam-gov.opportunities.description');
        Route::get('/sam-gov/opportunities/{samGovOpportunity}', [SamGovOpportunityController::class, 'show'])
            ->middleware('can:view-government-opportunities')
            ->name('sam-gov.opportunities.show');

        Route::get('/products', [ProductController::class, 'index'])
            ->middleware('can:view-products')
            ->name('products.index');
        Route::get('/products/print', [ProductController::class, 'print'])
            ->middleware('can:view-products')
            ->name('products.print');
        Route::get('/products/export/pdf', [ProductController::class, 'exportPdf'])
            ->middleware('can:view-products')
            ->name('products.export.pdf');
        Route::get('/products/export/word', [ProductController::class, 'exportWord'])
            ->middleware('can:view-products')
            ->name('products.export.word');
        Route::get('/products/create', [ProductController::class, 'create'])
            ->middleware('can:create-products')
            ->name('products.create');
        Route::post('/products/catalog', [ProductController::class, 'storeCatalog'])
            ->name('products.catalog');
        Route::post('/products/catalog-image', [ProductController::class, 'storeCatalogImage'])
            ->name('products.catalog-image.store');
        Route::post('/manufacturers', [ProductController::class, 'storeManufacturer'])
            ->name('manufacturers.store');
        Route::post('/product-models', [ProductController::class, 'storeModel'])
            ->name('product-models.store');
        Route::post('/product-types', [ProductController::class, 'storeType'])
            ->name('product-types.store');
        Route::post('/door-constructions', [ProductController::class, 'storeConstruction'])
            ->name('door-constructions.store');
        Route::post('/door-configurations', [ProductController::class, 'storeConfiguration'])
            ->name('door-configurations.store');
        Route::post('/door-frames', [ProductController::class, 'storeFrame'])
            ->name('door-frames.store');
        Route::post('/door-panels', [ProductController::class, 'storePanel'])
            ->name('door-panels.store');
        Route::post('/door-finishes', [ProductController::class, 'storeFinish'])
            ->name('door-finishes.store');
        Route::post('/door-hinges', [ProductController::class, 'storeHinge'])
            ->name('door-hinges.store');
        Route::post('/door-sound-seals', [ProductController::class, 'storeSoundSeal'])
            ->name('door-sound-seals.store');
        Route::post('/door-vision-lights', [ProductController::class, 'storeVisionLight'])
            ->name('door-vision-lights.store');
        Route::post('/door-thresholds', [ProductController::class, 'storeThreshold'])
            ->name('door-thresholds.store');
        Route::post('/door-handings', [ProductController::class, 'storeHanding'])
            ->name('door-handings.store');
        Route::post('/product-categories', [ProductController::class, 'storeCategory'])
            ->name('product-categories.store');
        Route::post('/product-subcategories', [ProductController::class, 'storeSubcategory'])
            ->name('product-subcategories.store');
        Route::post('/window-stc-ratings', [ProductController::class, 'storeWindowStc'])
            ->name('window-stc-ratings.store');
        Route::post('/window-thicknesses', [ProductController::class, 'storeWindowThickness'])
            ->name('window-thicknesses.store');
        Route::post('/window-weights', [ProductController::class, 'storeWindowWeight'])
            ->name('window-weights.store');
        Route::post('/window-class-types', [ProductController::class, 'storeWindowClassType'])
            ->name('window-class-types.store');
        Route::post('/window-glass-types', [ProductController::class, 'storeGlassType'])
            ->name('window-glass-types.store');
        Route::post('/window-glazing-types', [ProductController::class, 'storeGlazingType'])
            ->name('window-glazing-types.store');
        Route::post('/window-seals', [ProductController::class, 'storeSeal'])
            ->name('window-seals.store');
        Route::post('/tax-states', [ProductController::class, 'storeTaxState'])
            ->name('tax-states.store');
        Route::post('/products', [ProductController::class, 'store'])
            ->middleware('can:create-products')
            ->name('products.store');
        Route::get('/products/model-availability', [ProductController::class, 'modelAvailability'])
            ->name('products.model-availability');
        Route::get('/products/{product}', [ProductController::class, 'show'])
            ->middleware('can:view-products')
            ->name('products.show');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])
            ->middleware('can:update-products')
            ->name('products.edit');
        Route::patch('/products/{product}', [ProductController::class, 'update'])
            ->middleware('can:update-products')
            ->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])
            ->middleware('can:delete-products')
            ->name('products.destroy');

        Route::get('/services', [ServiceController::class, 'index'])
            ->middleware('can:view-services')
            ->name('services.index');
        Route::get('/services/create', [ServiceController::class, 'create'])
            ->middleware('can:create-services')
            ->name('services.create');
        Route::post('/services', [ServiceController::class, 'store'])
            ->name('services.store');
        Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])
            ->middleware('can:update-services')
            ->name('services.edit');
        Route::patch('/services/{service}', [ServiceController::class, 'update'])
            ->middleware('can:update-services')
            ->name('services.update');
        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])
            ->middleware('can:delete-services')
            ->name('services.destroy');

        foreach (['addendum-readings', 'drawing-scans'] as $scanner) {
            Route::get("/{$scanner}", [AddendumReadingController::class, 'index'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.index");
            Route::get("/{$scanner}/create", [AddendumReadingController::class, 'create'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.create");
            Route::post("/{$scanner}", [AddendumReadingController::class, 'store'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.store");
            Route::put("/{$scanner}/saved-keywords", [AddendumReadingController::class, 'updateSavedKeywords'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.saved-keywords.update");
            Route::post("/{$scanner}/{addendumReading}/links", [AddendumReadingController::class, 'storeLinks'])
                ->middleware('can:view-takeoff-pricing')
                ->name("{$scanner}.links.store");
            Route::post("/{$scanner}/{addendumReading}/search", [AddendumReadingController::class, 'saveSearch'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.search.store");
            Route::get("/{$scanner}/{addendumReading}", [AddendumReadingController::class, 'show'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.show");
            Route::get("/{$scanner}/{addendumReading}/edit", [AddendumReadingController::class, 'edit'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.edit");
            Route::post("/{$scanner}/{addendumReading}", [AddendumReadingController::class, 'update'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.update");
            Route::delete("/{$scanner}/{addendumReading}", [AddendumReadingController::class, 'destroy'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.destroy");
            Route::get("/{$scanner}/{addendumReading}/document", [AddendumReadingController::class, 'document'])
                ->middleware('can:view-document-scanner')
                ->name("{$scanner}.document");
            Route::get("/{$scanner}/{addendumReading}/pages/{page}", [AddendumReadingController::class, 'page'])
                ->middleware('can:view-document-scanner')
                ->whereNumber('page')
                ->name("{$scanner}.page");
            Route::get("/{$scanner}/{addendumReading}/crops/{crop}", [AddendumReadingController::class, 'crop'])
                ->middleware('can:view-document-scanner')
                ->whereNumber('crop')
                ->name("{$scanner}.crop");
        }

        Route::get('/contracts', [ProjectContractController::class, 'index'])
            ->middleware('can:view-contracts')
            ->name('contracts.index');
        Route::get('/contracts/create', [ProjectContractController::class, 'create'])
            ->middleware('can:view-contracts')
            ->name('contracts.create');
        Route::post('/contracts', [ProjectContractController::class, 'store'])
            ->middleware('can:view-contracts')
            ->name('contracts.store');
        Route::get('/contracts/{contract}', [ProjectContractController::class, 'show'])
            ->middleware('can:view-contracts')
            ->name('contracts.show');
        Route::get('/contracts/{contract}/edit', [ProjectContractController::class, 'edit'])
            ->middleware('can:view-contracts')
            ->name('contracts.edit');
        Route::patch('/contracts/{contract}', [ProjectContractController::class, 'update'])
            ->middleware('can:view-contracts')
            ->name('contracts.update');
        Route::delete('/contracts/{contract}', [ProjectContractController::class, 'destroy'])
            ->middleware('can:view-contracts')
            ->name('contracts.destroy');
        Route::get('/contract-signings', [ContractSigningController::class, 'index'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.index');
        Route::get('/contract-signings/create', [ContractSigningController::class, 'create'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.create');
        Route::post('/contract-signings', [ContractSigningController::class, 'store'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.store');
        Route::post('/contract-signings/email-templates', [ContractSigningController::class, 'storeEmailTemplate'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.email-templates.store');
        Route::post('/contract-signings/email-templates/import', [ContractSigningController::class, 'importEmailTemplate'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.email-templates.import');
        Route::patch('/contract-signings/email-templates/{emailTemplate}', [ContractSigningController::class, 'updateEmailTemplate'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.email-templates.update');
        Route::delete('/contract-signings/email-templates/{emailTemplate}', [ContractSigningController::class, 'destroyEmailTemplate'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.email-templates.destroy');
        Route::get('/contract-signings/{signing}', [ContractSigningController::class, 'show'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.show');
        Route::get('/contract-signings/{signing}/edit', [ContractSigningController::class, 'edit'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.edit');
        Route::patch('/contract-signings/{signing}', [ContractSigningController::class, 'update'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.update');
        Route::post('/contract-signings/{signing}/send', [ContractSigningController::class, 'send'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.send');
        Route::delete('/contract-signings/{signing}', [ContractSigningController::class, 'destroy'])
            ->middleware('can:view-contract-signings')
            ->name('contract-signings.destroy');
        Route::get('/leads', [LeadController::class, 'index'])
            ->middleware('can:view-leads')
            ->name('leads.index');
        Route::get('/leads/create', [LeadController::class, 'create'])
            ->middleware('can:view-leads')
            ->name('leads.create');
        Route::post('/leads', [LeadController::class, 'store'])
            ->middleware('can:view-leads')
            ->name('leads.store');
        Route::post('/leads/senders', [LeadController::class, 'storeSender'])
            ->middleware('can:view-leads')
            ->name('leads.senders.store');
        Route::get('/leads/{lead}', [LeadController::class, 'show'])
            ->middleware('can:view-leads')
            ->name('leads.show');
        Route::patch('/leads/{lead}/email', [LeadController::class, 'updateEmail'])
            ->middleware('can:view-leads')
            ->name('leads.email');
        Route::get('/leads/{lead}/email-preview', [LeadController::class, 'emailPreview'])
            ->middleware('can:view-leads')
            ->name('leads.email-preview');
        Route::post('/leads/{lead}/email-send', [LeadController::class, 'sendPreparedEmail'])
            ->middleware('can:view-leads')
            ->name('leads.email-send');
        Route::post('/leads/{lead}/reminders', [LeadController::class, 'storeReminder'])
            ->middleware('can:view-leads')
            ->name('leads.reminders.store');
        Route::delete('/leads/{lead}/reminders/{reminder}', [LeadController::class, 'destroyReminder'])
            ->middleware('can:view-leads')
            ->name('leads.reminders.destroy');
        Route::post('/leads/{lead}/details', [LeadController::class, 'storeDetail'])
            ->middleware('can:view-leads')
            ->name('leads.details.store');
        Route::post('/leads/{lead}/request-items', [LeadController::class, 'decideRequestItem'])
            ->middleware('can:view-leads')
            ->name('leads.request-items.decide');
        Route::delete('/leads/{lead}/details/{detail}', [LeadController::class, 'destroyDetail'])
            ->middleware('can:view-leads')
            ->name('leads.details.destroy');
        Route::get('/leads/{lead}/edit', [LeadController::class, 'edit'])
            ->middleware('can:view-leads')
            ->name('leads.edit');
        Route::patch('/leads/{lead}', [LeadController::class, 'update'])
            ->middleware('can:view-leads')
            ->name('leads.update');
        Route::delete('/leads/{lead}', [LeadController::class, 'destroy'])
            ->middleware('can:view-leads')
            ->name('leads.destroy');
        Route::get('/projects', [ProjectController::class, 'index'])
            ->middleware('can:view-projects')
            ->name('projects.index');
        Route::get('/projects/version', [ProjectController::class, 'version'])
            ->middleware('can:view-projects')
            ->name('projects.version');
        Route::get('/projects/print', [ProjectController::class, 'print'])
            ->middleware('can:view-projects')
            ->name('projects.print');
        Route::get('/projects/export/pdf', [ProjectController::class, 'exportPdf'])
            ->middleware('can:view-projects')
            ->name('projects.export.pdf');
        Route::get('/projects/export/word', [ProjectController::class, 'exportWord'])
            ->middleware('can:view-projects')
            ->name('projects.export.word');
        Route::get('/projects/export/csv', [ProjectController::class, 'exportCsv'])
            ->middleware('can:view-projects')
            ->name('projects.export.csv');
        Route::get('/projects/create', [ProjectController::class, 'create'])
            ->middleware('can:create-projects')
            ->name('projects.create');
        Route::get('/projects/name-availability', [ProjectController::class, 'nameAvailability'])
            ->name('projects.name-availability');
        Route::post('/project-statuses', [ProjectController::class, 'storeStatus'])
            ->name('project-statuses.store');
        Route::post('/project-priorities', [ProjectController::class, 'storePriority'])
            ->name('project-priorities.store');
        Route::post('/project-scope-types', [ProjectController::class, 'storeScopeType'])
            ->name('project-scope-types.store');
        Route::post('/projects/addendums/read', [ProjectController::class, 'readAddendum'])
            ->name('projects.addendums.read');
        Route::post('/projects/companies/{company}/users', [ProjectController::class, 'storeCompanyUser'])
            ->name('projects.companies.users.store');
        Route::delete('/projects/companies/{company}/users/{user}', [ProjectController::class, 'destroyCompanyUser'])
            ->name('projects.companies.users.destroy');
        Route::post('/projects', [ProjectController::class, 'store'])
            ->middleware('can:create-projects')
            ->name('projects.store');
        Route::post('/projects/quick', [ProjectController::class, 'quickStore'])
            ->middleware('can:create-projects')
            ->name('projects.quick-store');
        Route::get('/projects/{project}', [ProjectController::class, 'show'])
            ->middleware('can:view-projects')
            ->name('projects.show');
        Route::get('/projects/{project}/installation-estimates', [InstallationEstimateController::class, 'index'])
            ->middleware('can:view-projects')
            ->name('projects.installation-estimates.index');
        Route::post('/projects/{project}/installation-estimates', [InstallationEstimateController::class, 'store'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.store');
        Route::get('/projects/{project}/installation-estimates/export/csv', [InstallationEstimateController::class, 'exportCsv'])
            ->middleware('can:view-projects')
            ->name('projects.installation-estimates.export.csv');
        Route::get('/projects/{project}/installation-estimates/export/pdf', [InstallationEstimateController::class, 'exportPdf'])
            ->middleware('can:view-projects')
            ->name('projects.installation-estimates.export.pdf');
        Route::get('/projects/{project}/installation-estimates/print', [InstallationEstimateController::class, 'print'])
            ->middleware('can:view-projects')
            ->name('projects.installation-estimates.print');
        Route::post('/projects/{project}/installation-estimates/push-quotation', [InstallationEstimateController::class, 'pushQuotation'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.push-quotation');
        Route::patch('/projects/{project}/installation-estimates/{installationEstimatePackage}', [InstallationEstimateController::class, 'update'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.update');
        Route::post('/projects/{project}/installation-estimates/{installationEstimatePackage}/duplicate', [InstallationEstimateController::class, 'duplicate'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.duplicate');
        Route::delete('/projects/{project}/installation-estimates/{installationEstimatePackage}', [InstallationEstimateController::class, 'destroy'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.destroy');
        Route::get('/projects/{project}/installation-estimates/{installationEstimatePackage}/export/csv', [InstallationEstimateController::class, 'exportCsv'])
            ->middleware('can:view-projects')
            ->name('projects.installation-estimates.package.export.csv');
        Route::get('/projects/{project}/installation-estimates/{installationEstimatePackage}/export/pdf', [InstallationEstimateController::class, 'exportPdf'])
            ->middleware('can:view-projects')
            ->name('projects.installation-estimates.package.export.pdf');
        Route::get('/projects/{project}/installation-estimates/{installationEstimatePackage}/print', [InstallationEstimateController::class, 'print'])
            ->middleware('can:view-projects')
            ->name('projects.installation-estimates.package.print');
        Route::post('/projects/{project}/installation-estimates/{installationEstimatePackage}/lines', [InstallationEstimateController::class, 'storeLine'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.lines.store');
        Route::patch('/projects/{project}/installation-estimates/{installationEstimatePackage}/lines/{installationEstimateLine}', [InstallationEstimateController::class, 'updateLine'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.lines.update');
        Route::delete('/projects/{project}/installation-estimates/{installationEstimatePackage}/lines/{installationEstimateLine}', [InstallationEstimateController::class, 'destroyLine'])
            ->middleware('can:update-projects')
            ->name('projects.installation-estimates.lines.destroy');
        Route::get('/projects/{project}/print', [ProjectController::class, 'printProject'])
            ->middleware('can:view-projects')
            ->name('projects.document.print');
        Route::get('/projects/{project}/export/pdf', [ProjectController::class, 'exportProjectPdf'])
            ->middleware('can:view-projects')
            ->name('projects.document.export.pdf');
        Route::get('/projects/{project}/export/word', [ProjectController::class, 'exportProjectWord'])
            ->middleware('can:view-projects')
            ->name('projects.document.export.word');
        Route::get('/projects/{project}/addendums/{addendum}/document', [ProjectController::class, 'addendumDocument'])
            ->middleware('can:view-projects')
            ->name('projects.addendums.document');
        Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])
            ->middleware('can:update-projects')
            ->name('projects.edit');
        Route::patch('/projects/{project}', [ProjectController::class, 'update'])
            ->middleware('can:update-projects')
            ->name('projects.update');
        Route::patch('/projects/{project}/project-manager', [ProjectController::class, 'updateProjectManager'])
            ->middleware('can:update-projects')
            ->name('projects.project-manager');
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])
            ->middleware('can:delete-projects')
            ->name('projects.destroy');
        Route::patch('/client-companies/{company}', [ClientCompanyController::class, 'update'])
            ->middleware('can:update-projects')
            ->name('client-companies.update');
        Route::post('/client-companies/{company}/members', [ClientCompanyController::class, 'storeMember'])
            ->middleware('can:update-users')
            ->name('client-companies.members.store');
        Route::delete('/client-companies/{company}/members/{member}', [ClientCompanyController::class, 'destroyMember'])
            ->middleware('can:update-users')
            ->name('client-companies.members.destroy');
        Route::post('/projects/{project}/client-company', [ProjectClientAccessController::class, 'storeCompany'])
            ->middleware('can:update-projects')
            ->name('projects.client-company.store');
        Route::delete('/projects/{project}/client-company', [ProjectClientAccessController::class, 'destroyCompany'])
            ->middleware('can:update-projects')
            ->name('projects.client-company.destroy');
        Route::post('/projects/{project}/client-users', [ProjectClientAccessController::class, 'store'])
            ->middleware('can:update-projects')
            ->name('projects.client-users.store');
        Route::delete('/projects/{project}/client-users/{member}', [ProjectClientAccessController::class, 'destroy'])
            ->middleware('can:update-projects')
            ->name('projects.client-users.destroy');

        Route::post('/editor-images', [EditorImageController::class, 'store'])
            ->name('editor-images.store');
    });

Route::middleware(['auth', 'prevent-back-history', 'can:manage-user-defaults'])
    ->prefix('administration')
    ->name('admin.')
    ->group(function () {
        Route::get('/user-defaults', [UserDefaultsController::class, 'edit'])
            ->name('user-defaults.edit');
        Route::patch('/user-defaults', [UserDefaultsController::class, 'update'])
            ->name('user-defaults.update');
    });

Route::middleware(['auth', 'prevent-back-history', 'can:manage-access'])
    ->prefix('administration')
    ->name('admin.')
    ->group(function () {
        Route::get('/access-control', [AccessControlController::class, 'index'])
            ->name('access-control.index');
        Route::get('/access-control/permissions', [AccessControlController::class, 'edit'])
            ->name('access-control.edit');
        Route::patch('/access-control/level-order', [AccessControlController::class, 'reorder'])
            ->name('access-control.levels.order');
        Route::patch('/access-control/levels/{level}', [AccessControlController::class, 'rename'])
            ->name('access-control.levels.rename');
        Route::delete('/access-control/levels/{level}', [AccessControlController::class, 'destroy'])
            ->name('access-control.levels.destroy');
        Route::post('/access-control/levels', [AccessControlController::class, 'store'])
            ->name('access-control.levels.store');
        Route::patch('/access-control', [AccessControlController::class, 'update'])
            ->name('access-control.update');
    });

Route::middleware(['auth', 'prevent-back-history', 'can:manage-user-levels'])
    ->prefix('administration')
    ->name('admin.')
    ->group(function () {
        Route::get('/user-levels', [UserLevelController::class, 'index'])->name('user-levels.index');
        Route::get('/user-levels/create', [UserLevelController::class, 'create'])->name('user-levels.create');
        Route::post('/user-levels', [UserLevelController::class, 'store'])->name('user-levels.store');
        Route::get('/user-levels/{level}', [UserLevelController::class, 'show'])->name('user-levels.show');
        Route::get('/user-levels/{level}/edit', [UserLevelController::class, 'edit'])->name('user-levels.edit');
        Route::patch('/user-levels/{level}', [UserLevelController::class, 'update'])->name('user-levels.update');
        Route::delete('/user-levels/{level}', [UserLevelController::class, 'destroy'])->name('user-levels.destroy');
    });

require __DIR__.'/auth.php';
