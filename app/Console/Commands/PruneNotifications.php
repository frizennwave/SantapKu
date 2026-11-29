<?php

namespace App\Console\Commands;

use App\Models\Notification;
use Illuminate\Console\Command;

class PruneNotifications extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:prune {--days= : Umur minimal notifikasi (hari); default dari config}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hapus notifikasi yang sudah dibaca dan lebih lama dari batas retensi';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('santapku.notification_retention_days'));

        $count = Notification::where('is_read', true)
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("{$count} notifikasi dihapus (dibaca, lebih dari {$days} hari).");

        return self::SUCCESS;
    }
}
