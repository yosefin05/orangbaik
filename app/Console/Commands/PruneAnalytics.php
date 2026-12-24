<?php

namespace App\Console\Commands;

use App\Models\AnalyticsEvent;
use Illuminate\Console\Command;

class PruneAnalytics extends Command
{
    protected $signature = 'analytics:prune {--days= : Override retensi (hari)}';

    protected $description = 'Hapus event analytics mentah yang melewati masa retensi.';

    public function handle(): int
    {
        $days = max(30, (int) ($this->option('days') ?: config('analytics.retention_days')));
        $deleted = AnalyticsEvent::where('occurred_at', '<', now()->subDays($days))->delete();
        $this->info("Dihapus {$deleted} event lebih lama dari {$days} hari.");

        return self::SUCCESS;
    }
}
