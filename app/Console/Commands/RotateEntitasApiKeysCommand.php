<?php

namespace App\Console\Commands;

use App\Models\Tenant\Entitas;
use Illuminate\Console\Command;

class RotateEntitasApiKeysCommand extends Command
{
    protected $signature = 'entitas:rotate-api-keys
        {--all : Rotasi API key seluruh entitas, termasuk yang sudah memakai format aman}';

    protected $description = 'Rotasi API key entitas yang masih memakai format lama yang mudah ditebak menjadi kunci acak kriptografis';

    public function handle(): int
    {
        $rotateAll = (bool) $this->option('all');

        $query = Entitas::query()->orderBy('id_entitas');
        if (! $rotateAll) {
            $query->where(function ($q) {
                $q->whereNull('api_key')
                    ->orWhere('api_key', '')
                    ->orWhere('api_key', 'like', 'kdmp_key_%');
            });
        }

        $targets = $query->get();

        if ($targets->isEmpty()) {
            $this->info('Semua entitas sudah menggunakan API key acak yang aman.');

            return self::SUCCESS;
        }

        foreach ($targets as $entitas) {
            $entitas->api_key = Entitas::generateSecureApiKey();
            $entitas->saveQuietly();
            $this->line(" - Rotasi API key selesai untuk entitas #{$entitas->id_entitas} ({$entitas->kode_entitas})");
        }

        $this->info("Total {$targets->count()} API key entitas berhasil dirotasi.");

        return self::SUCCESS;
    }
}
