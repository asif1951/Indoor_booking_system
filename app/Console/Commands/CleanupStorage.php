<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Purono log + expired session file muche dey (booking/user/settings data-ke chhoy na).
 * Cron: daily 1 bar.
 */
class CleanupStorage extends Command
{
    protected $signature = 'app:cleanup {--log-days=14} {--session-days=7} {--max-log-mb=5}';

    protected $description = 'Delete old log files and expired session files, trim an oversized laravel.log';

    public function handle(): int
    {
        $logCut = now()->subDays((int) $this->option('log-days'))->getTimestamp();
        $sessCut = now()->subDays((int) $this->option('session-days'))->getTimestamp();
        $maxBytes = (int) $this->option('max-log-mb') * 1024 * 1024;

        $logs = $sessions = 0;

        // 1) purono log file (laravel-2026-01-01.log ityadi)
        foreach (File::glob(storage_path('logs/*.log')) as $f) {
            if (filemtime($f) < $logCut) {
                @unlink($f) && $logs++;
            } elseif (filesize($f) > $maxBytes) {
                // ekta boro log file hole shesh ~1000 line rekhe baki muche dao
                $lines = @file($f, FILE_IGNORE_NEW_LINES) ?: [];
                file_put_contents($f, implode("\n", array_slice($lines, -1000)) . "\n", LOCK_EX);
                $this->line('Trimmed ' . basename($f));
            }
        }

        // 2) purono session file (shudhu 7 din+ inactive; ekhon-kar login-e hat dey na)
        foreach (File::glob(storage_path('framework/sessions/*')) as $f) {
            if (is_file($f) && basename($f) !== '.gitignore' && filemtime($f) < $sessCut) {
                @unlink($f) && $sessions++;
            }
        }

        $this->info("Cleanup done: {$logs} log file(s), {$sessions} session file(s) removed.");

        return self::SUCCESS;
    }
}
