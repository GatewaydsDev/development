<?php

use App\Http\Controllers\Admin\PresenceController;
use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BidController;
use App\Http\Controllers\Api\ClientPortalController;
use App\Http\Controllers\Api\DailyOshaMeetingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EmployeeAttendanceController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\EmployeeWorkdayController;
use App\Http\Controllers\Api\EmployeeWorkScheduleController;
use App\Http\Controllers\Api\ForemanDailyTaskController;
use App\Http\Controllers\Api\ForemanFieldController;
use App\Http\Controllers\Api\ForemanJobProgressController;
use App\Http\Controllers\Api\ForemanScheduleController;
use App\Http\Controllers\Api\JobProgressOverviewController;
use App\Http\Controllers\Api\LoginLogController;
use App\Http\Controllers\Api\OshaSectionController;
use App\Http\Controllers\Api\PasskeyController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\SecurityManualController as ApiSecurityManualController;
use App\Http\Controllers\Api\UserAccessController;
use App\Http\Controllers\Api\UserLevelController;
use App\Http\Controllers\Api\UserProfileController;
use App\Http\Controllers\PostmarkWebhookController;
use App\Http\Controllers\TwilioWebhookController;
use App\Http\Middleware\ApplyAccessContext;
use App\Http\Middleware\LogAccessDenied;
use App\Http\Middleware\TrackPresence;
use Illuminate\Support\Facades\Route;

Route::get('/status', fn (): array => [
    'status' => 'ok',
    'app' => config('app.name'),
]);

Route::get('/app-version', AppVersionController::class)
    ->withoutMiddleware([
        ApplyAccessContext::class,
        LogAccessDenied::class,
        TrackPresence::class,
        'throttle:api',
    ])
    ->middleware('throttle:60,1,app-version')
    ->name('api.app-version');

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1,api-register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1,api-login');
    Route::post('two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:10,1,api-two-factor');
    Route::post('two-factor/send', [AuthController::class, 'twoFactorSend'])->middleware('throttle:6,1,api-two-factor-send');
    Route::get('forgot-password/challenge', [AuthController::class, 'forgotPasswordChallenge'])->middleware('throttle:10,1,api-forgot-password-challenge');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1,api-forgot-password');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1,api-reset-password');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('user', [AuthController::class, 'user']);
        Route::get('privileges', [AuthController::class, 'privileges']);
        Route::get('access', [UserAccessController::class, 'me']);
        Route::get('passkeys', [PasskeyController::class, 'index']);
        Route::delete('passkeys/{credential}', [PasskeyController::class, 'destroy']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('two-factor/phone', [AuthController::class, 'sendTwoFactorPhone'])->middleware('throttle:6,1,api-two-factor-phone');
        Route::post('two-factor/phone/confirm', [AuthController::class, 'confirmTwoFactorPhone'])->middleware('throttle:10,1,api-two-factor-phone-confirm');
        Route::put('two-factor', [AuthController::class, 'updateTwoFactor']);
        Route::post('profile', [AuthController::class, 'updateProfile']);
        Route::put('password', [AuthController::class, 'updatePassword']);
    });
});

Route::middleware('auth:sanctum')->get('/user', [AuthController::class, 'user']);
Route::middleware('auth:sanctum')->get('/profile', [UserProfileController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me/login-history', [LoginLogController::class, 'mine']);
    Route::get('/login-logs', [LoginLogController::class, 'index']);
    Route::get('/presence', [PresenceController::class, 'index']);
    Route::post('/presence/ping', [PresenceController::class, 'ping']);
});

Route::middleware('auth:sanctum')->prefix('client-portal')->group(function () {
    Route::get('/projects', [ClientPortalController::class, 'index']);
    Route::get('/quality-reports/{report:uuid}', [ClientPortalController::class, 'qualityReport']);
    Route::get('/projects/{project:uuid}', [ClientPortalController::class, 'show']);
    Route::get('/photos/{photo:uuid}', [ClientPortalController::class, 'photo']);
    Route::post('/projects/{project:uuid}/photos', [ClientPortalController::class, 'storePhoto']);
    Route::post('/projects/{project:uuid}/inquiries', [ClientPortalController::class, 'storeInquiry']);
    Route::post('/quotations/{quotation:uuid}/approve', [ClientPortalController::class, 'approveQuotation']);
});

Route::middleware('auth:sanctum')->get('/dashboard', [DashboardController::class, 'show']);

Route::middleware('auth:sanctum')->get('/me/work-schedule', [ForemanScheduleController::class, 'show']);
Route::middleware('auth:sanctum')->prefix('me')->group(function () {
    Route::get('/attendance', [ForemanFieldController::class, 'attendance']);
    Route::post('/attendance/{schedule:uuid}', [ForemanFieldController::class, 'recordAttendance']);
    Route::get('/quality-control', [ForemanFieldController::class, 'qualityControl']);
    Route::post('/quality-control/{schedule:uuid}/{dailyTask:uuid}', [ForemanFieldController::class, 'storeReport']);
});
Route::middleware('auth:sanctum')->get('/me/job-progress', [ForemanJobProgressController::class, 'index']);

Route::middleware('auth:sanctum')->prefix('job-progress')->group(function () {
    Route::get('/', [JobProgressOverviewController::class, 'index']);
    Route::get('/{schedule}', [JobProgressOverviewController::class, 'show']);
});

Route::middleware('auth:sanctum')->prefix('daily-osha-meetings')->group(function () {
    Route::get('/crew', [DailyOshaMeetingController::class, 'crew']);
    Route::get('/', [DailyOshaMeetingController::class, 'index']);
    Route::post('/', [DailyOshaMeetingController::class, 'store']);
    Route::post('/{dailyOshaMeeting}/attendees', [DailyOshaMeetingController::class, 'storeAttendee']);
    Route::delete('/{dailyOshaMeeting}/attendees/{attendee}', [DailyOshaMeetingController::class, 'destroyAttendee'])->scopeBindings();
    Route::get('/{dailyOshaMeeting}', [DailyOshaMeetingController::class, 'show']);
    Route::match(['put', 'patch'], '/{dailyOshaMeeting}', [DailyOshaMeetingController::class, 'update']);
    Route::delete('/{dailyOshaMeeting}', [DailyOshaMeetingController::class, 'destroy']);
});

Route::middleware('auth:sanctum')->prefix('security-manuals')->group(function () {
    Route::get('/', [ApiSecurityManualController::class, 'index']);
    Route::get('/{securityManual}', [ApiSecurityManualController::class, 'show']);
    Route::post('/{securityManual}/acknowledge', [ApiSecurityManualController::class, 'acknowledge']);
    Route::post('/reports', [ApiSecurityManualController::class, 'storeReport']);
});

Route::middleware('auth:sanctum')->prefix('osha-sections')->group(function () {
    Route::get('/', [OshaSectionController::class, 'index']);
    Route::post('/', [OshaSectionController::class, 'store']);
    Route::post('/{oshaSection}/presentations', [OshaSectionController::class, 'storePresentation']);
    Route::get('/{oshaSection}', [OshaSectionController::class, 'show']);
    Route::match(['put', 'patch'], '/{oshaSection}', [OshaSectionController::class, 'update']);
    Route::delete('/{oshaSection}', [OshaSectionController::class, 'destroy']);
});

Route::middleware('auth:sanctum')->prefix('me/daily-tasks')->group(function () {
    Route::get('/', [ForemanDailyTaskController::class, 'index']);
    Route::post('/schedules/{schedule:uuid}', [ForemanDailyTaskController::class, 'store']);
    Route::patch('/schedules/{schedule:uuid}/{dailyTask:uuid}', [ForemanDailyTaskController::class, 'updateDefinition']);
    Route::delete('/schedules/{schedule:uuid}/{dailyTask:uuid}', [ForemanDailyTaskController::class, 'destroyDefinition']);
    Route::post('/{dailyTask}/progress', [ForemanDailyTaskController::class, 'progress']);
    Route::get('/photos/{photo}', [ForemanDailyTaskController::class, 'photo'])->name('api.daily-task-photos.show');
    Route::delete('/photos/{photo}', [ForemanDailyTaskController::class, 'destroyPhoto']);
});

Route::middleware('auth:sanctum')->prefix('bids')->group(function () {
    Route::get('/', [BidController::class, 'index']);
    Route::get('/version', [BidController::class, 'version']);
    Route::get('/options', [BidController::class, 'options']);
    Route::post('/', [BidController::class, 'store']);
    Route::get('/{bid}', [BidController::class, 'show']);
    Route::match(['put', 'patch'], '/{bid}', [BidController::class, 'update']);
});

Route::middleware('auth:sanctum')->prefix('quotations')->group(function () {
    Route::get('/', [QuotationController::class, 'index']);
    Route::get('/version', [QuotationController::class, 'version']);
    Route::get('/options', [QuotationController::class, 'options']);
    Route::post('/', [QuotationController::class, 'store']);
    Route::get('/{quotation}', [QuotationController::class, 'show']);
    Route::match(['put', 'patch'], '/{quotation}', [QuotationController::class, 'update']);
});

Route::middleware('auth:sanctum')->get('/users/access', [UserAccessController::class, 'index']);

Route::middleware('auth:sanctum')->prefix('user-levels')->group(function () {
    Route::get('/', [UserLevelController::class, 'index']);
    Route::post('/', [UserLevelController::class, 'store']);
    Route::get('/{userLevel}', [UserLevelController::class, 'show']);
    Route::match(['put', 'patch'], '/{userLevel}', [UserLevelController::class, 'update']);
});

Route::middleware('auth:sanctum')->prefix('employees')->group(function () {
    Route::get('/', [EmployeeController::class, 'index']);
    Route::get('/version', [EmployeeController::class, 'version']);
    Route::get('/options', [EmployeeController::class, 'options']);
    Route::post('/languages', [EmployeeController::class, 'storeLanguage']);
    Route::get('/skills/version', [EmployeeController::class, 'skillsVersion']);
    Route::post('/skills', [EmployeeController::class, 'storeSkill']);
    Route::post('/certifications', [EmployeeController::class, 'storeCertification']);
    Route::post('/professions', [EmployeeController::class, 'storeProfession']);
    Route::get('/schedules', [EmployeeWorkScheduleController::class, 'index']);
    Route::get('/schedules/options', [EmployeeWorkScheduleController::class, 'options']);
    Route::post('/schedules', [EmployeeWorkScheduleController::class, 'store']);
    Route::get('/schedules/{schedule}', [EmployeeWorkScheduleController::class, 'show']);
    Route::match(['put', 'patch'], '/schedules/{schedule}', [EmployeeWorkScheduleController::class, 'update']);
    Route::delete('/schedules/{schedule}', [EmployeeWorkScheduleController::class, 'destroy']);
    Route::get('/workday', [EmployeeWorkdayController::class, 'show']);
    Route::post('/workday/check-in', [EmployeeWorkdayController::class, 'checkIn']);
    Route::get('/attendance', [EmployeeAttendanceController::class, 'index']);
    Route::get('/attendance/options', [EmployeeAttendanceController::class, 'options']);
    Route::get('/attendance/existing', [EmployeeAttendanceController::class, 'existing']);
    Route::post('/attendance', [EmployeeAttendanceController::class, 'store']);
    Route::post('/attendance/bulk', [EmployeeAttendanceController::class, 'bulkStore']);
    Route::get('/attendance/{attendanceWeek}', [EmployeeAttendanceController::class, 'show']);
    Route::match(['put', 'patch'], '/attendance/{attendanceWeek}', [EmployeeAttendanceController::class, 'update']);
    Route::delete('/attendance/{attendanceWeek}', [EmployeeAttendanceController::class, 'destroy']);
    Route::post('/', [EmployeeController::class, 'store']);
    Route::get('/{employee}', [EmployeeController::class, 'show']);
    Route::match(['put', 'patch'], '/{employee}', [EmployeeController::class, 'update']);
    Route::delete('/{employee}', [EmployeeController::class, 'destroy']);
});

Route::middleware('auth:sanctum')->prefix('projects')->group(function () {
    Route::get('/', [ProjectController::class, 'index']);
    Route::get('/overview', [ProjectController::class, 'overview']);
    Route::get('/version', [ProjectController::class, 'version']);
    Route::get('/options', [ProjectController::class, 'options']);
    Route::post('/', [ProjectController::class, 'store']);
    Route::get('/{project}/export/pdf', [ProjectController::class, 'exportPdf']);
    Route::get('/{project}/export/docx', [ProjectController::class, 'exportWord']);
    Route::get('/{project}', [ProjectController::class, 'show']);
    Route::match(['put', 'patch'], '/{project}', [ProjectController::class, 'update']);
    Route::delete('/{project}', [ProjectController::class, 'destroy']);
});

Route::post('/webhooks/postmark', [PostmarkWebhookController::class, 'store'])
    ->middleware('throttle:60,1,postmark-webhook')
    ->name('webhooks.postmark');
Route::post('/webhooks/twilio', [TwilioWebhookController::class, 'store'])
    ->middleware('throttle:60,1,twilio-webhook')
    ->name('twilio.webhook');
