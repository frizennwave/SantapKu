<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SeedIfEmpty extends Command
{
    protected $signature = 'santapku:seed-if-empty';

    protected $description = 'Jalankan DatabaseSeeder hanya jika tabel users masih kosong (aman dipanggil tiap boot).';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->info('Database sudah berisi data; seeding dilewati.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--force' => true]);

        return self::SUCCESS;
    }
}
