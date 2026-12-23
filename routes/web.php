<?php

use App\Http\Controllers\AdminAccountChangeRequestController;
use App\Http\Controllers\AdminMessageController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CommunicationsController;
use App\Http\Controllers\ConversationOversightController;
use App\Http\Controllers\CustomerRelationsPermissionController;
use App\Http\Controllers\CustomerRelationsWorkspaceController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\PendingEventsController;
use App\Http\Controllers\PrivateAccountHistoryController;
use App\Http\Controllers\PrivateChatController;
use App\Http\Controllers\PublicTicketController;
use App\Http\Controllers\RoleDashboardController;
use App\Http\Controllers\StaffGovernanceController;
use App\Http\Controllers\StaffTicketController;
use App\Http\Controllers\SuperAdminProfileController;
use App\Http\Controllers\SystemHistoryController;
use App\Http\Controllers\TicketAccessController;
use App\Http\Controllers\TicketCrGrantController;
use App\Http\Controllers\TicketResolutionReportController;
use App\Http\Controllers\TicketResponsibilityController;
use App\Http\Controllers\TicketWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::get('/submit-ticket', [PublicTicketController::class, 'create'])->name('public-tickets.create');
Route::post('/submit-ticket', [PublicTicketController::class, 'store'])->middleware('throttle:5,1')->name('public-tickets.store');
Route::get('/ticket/access/{token}', [TicketAccessController::class, 'confirm'])->middleware('throttle:20,1')->name('ticket.access.confirm');
Route::post('/ticket/access/{token}', [TicketAccessController::class, 'storeConfirmation'])->middleware('throttle:10,1')->name('ticket.access.confirm.store');
Route::get('/my-tickets', [TicketAccessController::class, 'index'])->name('customer-tickets.index');
Route::get('/my-tickets/{reference}', [TicketAccessController::class, 'show'])->name('customer-tickets.show');
Route::get('/my-tickets/{reference}/follow-up', [TicketWorkspaceController::class, 'customerFollowUpForm'])->name('customer-tickets.follow-ups.create');
Route::post('/my-tickets/{reference}/follow-up', [TicketWorkspaceController::class, 'customerFollowUp'])->middleware('throttle:5,1')->name('customer-tickets.follow-ups.store');

Route::middleware('auth')->group(function (): void {
    Route::get('/tickets', [TicketWorkspaceController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/history', [TicketWorkspaceController::class, 'historical'])->name('tickets.history');
    Route::get('/tickets/resolution-verifications', [TicketResolutionReportController::class, 'verificationQueue'])->name('tickets.resolution-verifications.index');
    Route::get('/tickets/create', [StaffTicketController::class, 'create'])->middleware('can:create,App\\Models\\Ticket')->name('tickets.create');
    Route::post('/tickets', [StaffTicketController::class, 'store'])->middleware('can:create,App\\Models\\Ticket')->name('tickets.store');
    Route::get('/tickets/{ticket}', [TicketWorkspaceController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::patch('/tickets/{ticket}/lifecycle', [TicketWorkspaceController::class, 'transition'])->name('tickets.lifecycle.update');
    Route::patch('/tickets/{ticket}/assignment', [TicketWorkspaceController::class, 'assign'])->name('tickets.assignment.update');
    Route::patch('/tickets/{ticket}/classification', [TicketWorkspaceController::class, 'classification'])->name('tickets.classification.update');
    Route::post('/tickets/{ticket}/transfer', [TicketWorkspaceController::class, 'transfer'])->name('tickets.transfer');
    Route::post('/ticket-routing-warnings/{warning}/review', [TicketWorkspaceController::class, 'reviewRoutingWarning'])->name('tickets.routing-warnings.review');
    Route::get('/ticket-transfers/outgoing', [TicketWorkspaceController::class, 'outgoingTransfers'])->name('tickets.transfers.outgoing');
    Route::get('/ticket-transfers/incoming', [TicketWorkspaceController::class, 'incomingTransfers'])->name('tickets.transfers.incoming');
    Route::patch('/tickets/{ticket}/priority', [TicketWorkspaceController::class, 'priority'])->name('tickets.priority.update');
    Route::post('/tickets/{ticket}/follow-ups', [TicketWorkspaceController::class, 'followUp'])->name('tickets.follow-ups.store');
    Route::get('/tickets/{ticket}/resolution-reports', [TicketResolutionReportController::class, 'index'])->whereNumber('ticket')->name('tickets.resolution-reports.index');
    Route::get('/tickets/{ticket}/resolution-reports/create', [TicketResolutionReportController::class, 'create'])->whereNumber('ticket')->name('tickets.resolution-reports.create');
    Route::post('/tickets/{ticket}/resolution-reports', [TicketResolutionReportController::class, 'store'])->whereNumber('ticket')->name('tickets.resolution-reports.store');
    Route::get('/tickets/{ticket}/resolution-reports/{resolutionReport}', [TicketResolutionReportController::class, 'show'])->whereNumber(['ticket', 'resolutionReport'])->name('tickets.resolution-reports.show');
    Route::post('/tickets/{ticket}/resolution-reports/{resolutionReport}/verification', [TicketResolutionReportController::class, 'decideVerification'])->whereNumber(['ticket', 'resolutionReport'])->name('tickets.resolution-reports.verification.store');
    Route::post('/tickets/{ticket}/resolution-reports/{resolutionReport}/evidence', [TicketResolutionReportController::class, 'uploadEvidence'])->whereNumber(['ticket', 'resolutionReport'])->name('tickets.resolution-reports.evidence.store');
    Route::get('/tickets/{ticket}/resolution-reports/{resolutionReport}/evidence/{evidence}', [TicketResolutionReportController::class, 'downloadEvidence'])->whereNumber(['ticket', 'resolutionReport', 'evidence'])->name('tickets.resolution-reports.evidence.download');
    Route::get('/tickets/{ticket}/cr-grants', [TicketCrGrantController::class, 'index'])->name('tickets.cr-grants.index');
    Route::post('/tickets/{ticket}/cr-grants', [TicketCrGrantController::class, 'store'])->name('tickets.cr-grants.store');
    Route::delete('/tickets/{ticket}/cr-grants/{grant}', [TicketCrGrantController::class, 'revoke'])->name('tickets.cr-grants.revoke');
    Route::patch('/tickets/{ticket}/cr-grants/{grant}/expiry', [TicketCrGrantController::class, 'extend'])->name('tickets.cr-grants.extend');
    Route::delete('/tickets/{ticket}/cr-grants/recipient/{recipient}', [TicketCrGrantController::class, 'revokeAll'])->name('tickets.cr-grants.revoke-all');
    Route::post('/tickets/{ticket}/access-link', [TicketAccessController::class, 'issue'])->middleware('can:manageAccessLinks,App\\Models\\Ticket')->name('tickets.access-link.store');
});

Route::get('/dashboard', [RoleDashboardController::class, 'index'])
    ->middleware('auth')
    ->name('dashboard');

Route::middleware(['auth', 'can:view-system-history'])->prefix('system-history')->name('system-history.')->group(function () {
    Route::get('/', [SystemHistoryController::class, 'index'])->name('index');
    Route::get('/{eventId}', [SystemHistoryController::class, 'show'])->whereNumber('eventId')->name('show');
});

Route::middleware(['auth', 'can:access-customer-relations-workspace'])->prefix('customer-relations')->name('cr.')->group(function () {
    Route::get('/', [CustomerRelationsWorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::get('/review-queue', [CustomerRelationsWorkspaceController::class, 'reviewQueue'])->middleware('can:access-cr-review_queue')->name('review-queue');
    Route::get('/completion-reviews', [CustomerRelationsWorkspaceController::class, 'completionReviews'])->middleware('can:access-cr-completion_reviews')->name('completion-reviews');
    Route::get('/resolution-reports', [CustomerRelationsWorkspaceController::class, 'resolutionReports'])->middleware('can:access-cr-resolution_reports')->name('resolution-reports');
    Route::get('/review-history', [CustomerRelationsWorkspaceController::class, 'reviewHistory'])->middleware('can:access-cr-review_history')->name('review-history');
    Route::get('/customer-communication', [CustomerRelationsWorkspaceController::class, 'customerCommunication'])->middleware('can:access-cr-customer_communication')->name('customer-communication');
    Route::get('/department-events', [CustomerRelationsWorkspaceController::class, 'departmentEvents'])->middleware('can:access-cr-department_events')->name('department-events');
});

Route::middleware('auth')->prefix('staff/{user}/customer-relations-permissions')->name('staff.cr-permissions.')->group(function () {
    Route::get('/', [CustomerRelationsPermissionController::class, 'index'])->name('index');
    Route::post('/', [CustomerRelationsPermissionController::class, 'store'])->name('store');
    Route::patch('/{grant}', [CustomerRelationsPermissionController::class, 'revoke'])->name('revoke');
});

Route::middleware(['auth', 'can:access-admin-messaging'])->prefix('admin-messages')->name('admin-messages.')->group(function () {
    Route::get('/', [AdminMessageController::class, 'inbox'])->name('inbox');
    Route::get('/sent', [AdminMessageController::class, 'sent'])->name('sent');
    Route::get('/create', [AdminMessageController::class, 'create'])->name('create');
    Route::post('/', [AdminMessageController::class, 'store'])->name('store');
    Route::get('/{adminMessage}', [AdminMessageController::class, 'show'])->name('show');
    Route::post('/{adminMessage}/acknowledge', [AdminMessageController::class, 'acknowledge'])->name('acknowledge');
    Route::patch('/{adminMessage}/archive', [AdminMessageController::class, 'archive'])->name('archive');
});

Route::middleware(['auth', 'can:private-chat-oversight'])->prefix('private-chat-oversight')->name('private-chat-oversight.')->group(function () {
    Route::get('/', [ConversationOversightController::class, 'index'])->name('index');
    Route::post('/{conversation}/review', [ConversationOversightController::class, 'show'])->name('show');
    Route::patch('/{conversation}/archive', [ConversationOversightController::class, 'archive'])->name('archive');
    Route::patch('/{conversation}/restrict', [ConversationOversightController::class, 'restrict'])->name('restrict');
});

Route::middleware('auth')->prefix('private-chat')->name('private-chat.')->group(function () {
    Route::get('/', [PrivateChatController::class, 'index'])->name('index');
    Route::post('/start', [PrivateChatController::class, 'start'])->name('start');
    Route::get('/{conversation}', [PrivateChatController::class, 'show'])->name('show');
    Route::post('/{conversation}/messages', [PrivateChatController::class, 'send'])->name('send');
});

Route::middleware('auth')->prefix('communications')->name('communications.')->group(function () {
    Route::get('/', [CommunicationsController::class, 'index'])->name('index');
    Route::get('/history', [CommunicationsController::class, 'history'])->name('history');
    Route::get('/history/notifications/{notification}', [CommunicationsController::class, 'historyNotification'])->name('history.notifications.show');
    Route::get('/history/{message}', [CommunicationsController::class, 'historyShow'])->name('history.show');
    Route::get('/create', [CommunicationsController::class, 'create'])->middleware('can:send-any-communication')->name('create');
    Route::post('/', [CommunicationsController::class, 'store'])->middleware('can:send-any-communication')->name('store');
    Route::get('/notifications/{notification}', [CommunicationsController::class, 'notification'])->name('notification');
    Route::get('/sent/{message}', [CommunicationsController::class, 'sent'])->name('sent');
    Route::get('/{message}', [CommunicationsController::class, 'show'])->name('show');
    Route::post('/{message}/acknowledge', [CommunicationsController::class, 'acknowledge'])->name('acknowledge');
});

Route::get('/pending-events', [PendingEventsController::class, 'index'])
    ->middleware(['auth', 'can:view-pending-events'])
    ->name('pending-events.index');

Route::middleware('auth')->prefix('profile')->name('profile.')->group(function () {
    Route::get('/', [SuperAdminProfileController::class, 'show'])->name('show');
    Route::get('/history', [PrivateAccountHistoryController::class, 'own'])->name('history');
    Route::patch('/', [SuperAdminProfileController::class, 'update'])->name('update');
    Route::patch('/password', [SuperAdminProfileController::class, 'updatePassword'])->name('password.update');
});

Route::middleware(['auth', 'can:manage-departments'])->prefix('departments')->name('departments.')->group(function () {
    Route::get('/', [DepartmentController::class, 'index'])->name('index');
    Route::post('/', [DepartmentController::class, 'store'])->name('store');
    Route::get('/{department}/edit', [DepartmentController::class, 'edit'])->name('edit');
    Route::put('/{department}', [DepartmentController::class, 'update'])->name('update');
    Route::patch('/{department}/activation', [DepartmentController::class, 'activation'])->name('activation');
});

Route::middleware(['auth', 'can:manage-departments'])->prefix('ticket-responsibilities')->name('ticket-responsibilities.')->group(function (): void {
    Route::get('/', [TicketResponsibilityController::class, 'index'])->name('index');
    Route::post('/', [TicketResponsibilityController::class, 'store'])->name('store');
    Route::put('/{responsibility}', [TicketResponsibilityController::class, 'update'])->whereNumber('responsibility')->name('update');
    Route::delete('/{responsibility}', [TicketResponsibilityController::class, 'deactivate'])->whereNumber('responsibility')->name('deactivate');
});

Route::middleware(['auth', 'can:view-governance-audit'])->prefix('governance-requests')->name('governance-requests.')->group(function () {
    Route::get('/', [StaffGovernanceController::class, 'governanceIndex'])->name('index');
    Route::post('/', [StaffGovernanceController::class, 'storeRequest'])->name('store');
    Route::patch('/{staffGovernanceRequest}', [StaffGovernanceController::class, 'review'])->name('review');
});

Route::middleware('auth')->prefix('admin-account-change-requests')->name('admin-account-change-requests.')->group(function () {
    Route::get('/', [AdminAccountChangeRequestController::class, 'index'])->name('index');
    Route::patch('/{adminAccountChangeRequest}', [AdminAccountChangeRequestController::class, 'review'])->name('review');
});

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
})->name('home');

Route::middleware('auth')->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [StaffGovernanceController::class, 'index'])->name('index');
    Route::get('/create', [StaffGovernanceController::class, 'create'])->name('create');
    Route::get('/{userId}/private-history', [PrivateAccountHistoryController::class, 'show'])->name('private-history');
    Route::get('/{user}/admin-account-change-requests/create', [AdminAccountChangeRequestController::class, 'create'])->name('admin-change-requests.create');
    Route::post('/{user}/admin-account-change-requests', [AdminAccountChangeRequestController::class, 'store'])->name('admin-change-requests.store');
    Route::get('/{user}/edit', [StaffGovernanceController::class, 'edit'])->name('edit');
    Route::post('/', [StaffGovernanceController::class, 'store'])->name('store');
    Route::put('/{user}', [StaffGovernanceController::class, 'update'])->name('update');
    Route::patch('/{user}/activation', [StaffGovernanceController::class, 'activation'])->name('activation');
    Route::post('/{user}/requests', [StaffGovernanceController::class, 'requestPromotion'])->name('requests.store');
    Route::patch('/requests/{staffGovernanceRequest}', [StaffGovernanceController::class, 'review'])->name('requests.review');
});
