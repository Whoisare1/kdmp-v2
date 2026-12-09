<?php

namespace App\Console\Commands;

use App\Services\Gudang\KedaluwarsaNotificationService;
use Illuminate\Console\Command;

class CekBarangKedaluwarsaNotifikasi extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gudang:cek-kedaluwarsa';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kirim notifikasi database ke admin_gudang dan manajer untuk batch barang yang sudah atau mendekati kedaluwarsa';

    /**
     * Execute the console command.
     */
    public function handle(KedaluwarsaNotificationService $service): int
    {
        $hasil = $service->kirimNotifikasiBatch();

        $this->info(sprintf(
            'Dikirim %d notifikasi batch kedaluwarsa dan %d notifikasi mendekati kedaluwarsa.',
            $hasil['kedaluwarsa'],
            $hasil['mendekati'],
        ));

        return self::SUCCESS;
    }
}
