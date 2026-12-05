<?php

use App\Http\Controllers\IntegrationApiController;
use App\Http\Controllers\IntegrationApiV2AdminController;
use App\Http\Controllers\IntegrationApiV2Controller;
use App\Http\Middleware\AuditIntegrationApi;
use App\Http\Middleware\AuthenticateIntegrationToken;
use App\Http\Middleware\EnsureIntegrationApiEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')
    ->middleware([EnsureIntegrationApiEnabled::class, AuditIntegrationApi::class, 'throttle:integration-api', AuthenticateIntegrationToken::class])
    ->group(function (): void {
        Route::get('health', [IntegrationApiController::class, 'health'])->name('health');
        Route::get('summary', [IntegrationApiController::class, 'summary'])->name('summary');
        Route::get('devices', [IntegrationApiController::class, 'devices'])->name('devices');
        Route::get('backups/recent', [IntegrationApiController::class, 'recentBackups'])->name('backups.recent');
        Route::get('failures', [IntegrationApiController::class, 'failures'])->name('failures');
    });

Route::prefix('v2')->name('api.v2.')
    ->middleware([EnsureIntegrationApiEnabled::class, AuditIntegrationApi::class, 'throttle:integration-api', AuthenticateIntegrationToken::class])
    ->group(function (): void {
        Route::get('capabilities', [IntegrationApiV2Controller::class, 'capabilities'])->name('capabilities');
        Route::get('health', [IntegrationApiController::class, 'health'])->name('health');
        Route::get('system-health', [IntegrationApiV2Controller::class, 'systemHealth'])->name('system-health');
        Route::get('summary', [IntegrationApiController::class, 'summary'])->name('summary');
        Route::get('backup-health', [IntegrationApiV2Controller::class, 'backupHealth'])->name('backup-health');
        Route::get('device-health', [IntegrationApiV2Controller::class, 'deviceHealth'])->name('device-health');
        Route::get('reports/summary', [IntegrationApiV2Controller::class, 'reportSummary'])->name('reports.summary');
        Route::get('reports/failures', [IntegrationApiV2Controller::class, 'reportFailures'])->name('reports.failures');
        Route::get('sites', [IntegrationApiV2Controller::class, 'sites'])->name('sites.index');
        Route::get('sites/{site}', [IntegrationApiV2Controller::class, 'site'])->whereNumber('site')->name('sites.show');
        Route::get('devices', [IntegrationApiV2Controller::class, 'devices'])->name('devices.index');
        Route::get('devices/{device}', [IntegrationApiV2Controller::class, 'device'])->whereNumber('device')->name('devices.show');
        Route::get('credentials', [IntegrationApiV2Controller::class, 'credentials'])->name('credentials.index');
        Route::get('ftp/accounts', [IntegrationApiV2Controller::class, 'ftpAccounts'])->name('ftp.accounts.index');
        Route::get('ftp/receipts', [IntegrationApiV2Controller::class, 'ftpReceipts'])->name('ftp.receipts.index');
        Route::get('ftp/integrations', [IntegrationApiV2Controller::class, 'ftpIntegrations'])->name('ftp.integrations.index');
        Route::get('policies', [IntegrationApiV2Controller::class, 'policies'])->name('policies.index');
        Route::get('associations', [IntegrationApiV2Controller::class, 'associations'])->name('associations.index');
        Route::get('executions', [IntegrationApiV2Controller::class, 'executions'])->name('executions.index');
        Route::get('executions/{execution}', [IntegrationApiV2Controller::class, 'execution'])->whereNumber('execution')->name('executions.show');
        Route::get('artifacts', [IntegrationApiV2Controller::class, 'artifacts'])->name('artifacts.index');
        Route::get('artifacts/{artifact}', [IntegrationApiV2Controller::class, 'artifact'])->whereNumber('artifact')->name('artifacts.show');
        Route::get('artifacts/{artifact}/download', [IntegrationApiV2Controller::class, 'downloadArtifact'])
            ->whereNumber('artifact')->middleware('throttle:integration-artifact-download')->name('artifacts.download');

        Route::prefix('admin')->name('admin.')->group(function (): void {
            Route::get('users', [IntegrationApiV2AdminController::class, 'users'])->name('users.index');
            Route::get('users/{user}', [IntegrationApiV2AdminController::class, 'user'])->whereNumber('user')->name('users.show');
            Route::get('audit', [IntegrationApiV2AdminController::class, 'audit'])->name('audit.index');
            Route::get('alerts', [IntegrationApiV2AdminController::class, 'alerts'])->name('alerts.index');
            Route::get('notifications', [IntegrationApiV2AdminController::class, 'notifications'])->name('notifications');
            Route::get('notifications/deliveries', [IntegrationApiV2AdminController::class, 'notificationDeliveries'])->name('notifications.deliveries');
            Route::get('telegram/backup-copies', [IntegrationApiV2AdminController::class, 'backupCopies'])->name('telegram.backup-copies');
            Route::get('tokens', [IntegrationApiV2AdminController::class, 'tokens'])->name('tokens.index');
            Route::get('settings', [IntegrationApiV2AdminController::class, 'settings'])->name('settings');
        });
    });
