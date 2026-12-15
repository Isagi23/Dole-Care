<?php

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('dole:prune-audit-logs {--days= : Override retention days from System Settings}', function () {
    $days = (int) ($this->option('days') ?: SystemSetting::get('audit_log_retention_days', '365'));
    $days = max(30, $days);
    $cutoff = now()->subDays($days);

    $deleted = AuditLog::where('created_at', '<', $cutoff)->delete();

    $this->info("Pruned {$deleted} audit log entries older than {$days} days (before {$cutoff->toDateString()}).");
})->purpose('Prune old audit log entries according to the configured retention period');

Artisan::command('dole:prune-expired-tokens', function () {
    $deletedTokens = 0;
    if (Schema::hasTable('password_reset_tokens')) {
        $deletedTokens = DB::table('password_reset_tokens')
            ->where('created_at', '<', now()->subHours(2))
            ->delete();
    }

    $clearedRecovery = 0;
    if (Schema::hasTable('users') && Schema::hasColumn('users', 'recovery_code_expires_at')) {
        $clearedRecovery = DB::table('users')
            ->whereNotNull('recovery_code_expires_at')
            ->where('recovery_code_expires_at', '<', now())
            ->update([
                'recovery_code_hash' => null,
                'recovery_code_expires_at' => null,
            ]);
    }

    $this->info("Cleared {$deletedTokens} expired reset tokens and {$clearedRecovery} expired offline recovery codes.");
})->purpose('Purge expired password reset tokens and offline recovery codes');

Artisan::command('dole:backup-db', function (DatabaseBackupService $backupService) {
    $result = $backupService->createBackup();
    $this->info(sprintf(
        'Backup saved: %s (%d tables, %d rows, %s)',
        $result['filename'],
        $result['table_count'],
        $result['row_count'],
        $backupService->formatBytes($result['size_bytes'])
    ));
})->purpose('Create a gzip-compressed full database backup (.sql.gz) in storage/app/backups');

Schedule::command('dole:prune-expired-tokens')->hourly();
Schedule::command('dole:prune-audit-logs')->dailyAt('02:00');
Schedule::command('dole:backup-db')->dailyAt('02:30');
