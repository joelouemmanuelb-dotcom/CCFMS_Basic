<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\SuperAdminProfileController;
use App\Http\Controllers\PrivateAccountHistoryController;
use App\Http\Controllers\StaffGovernanceController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\PendingEventsController;
use App\Http\Controllers\RoleDashboardController;
use App\Http\Controllers\CustomerRelationsWorkspaceController;
use App\Http\Controllers\AdminMessageController;
use App\Http\Controllers\AdminAccountChangeRequestController;
use App\Http\Controllers\CustomerRelationsPermissionController;
use App\Http\Controllers\SystemHistoryController;
use App\Http\Controllers\ConversationOversightController;
use App\Http\Controllers\PrivateChatController;
use App\Http\Controllers\CommunicationsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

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
    Route::get('/',[CommunicationsController::class,'index'])->name('index');
    Route::get('/history',[CommunicationsController::class,'history'])->name('history');
    Route::get('/history/notifications/{notification}',[CommunicationsController::class,'historyNotification'])->name('history.notifications.show');
    Route::get('/history/{message}',[CommunicationsController::class,'historyShow'])->name('history.show');
    Route::get('/create',[CommunicationsController::class,'create'])->middleware('can:send-any-communication')->name('create');
    Route::post('/',[CommunicationsController::class,'store'])->middleware('can:send-any-communication')->name('store');
    Route::get('/notifications/{notification}',[CommunicationsController::class,'notification'])->name('notification');
    Route::get('/sent/{message}',[CommunicationsController::class,'sent'])->name('sent');
    Route::get('/{message}',[CommunicationsController::class,'show'])->name('show');
    Route::post('/{message}/acknowledge',[CommunicationsController::class,'acknowledge'])->name('acknowledge');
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
