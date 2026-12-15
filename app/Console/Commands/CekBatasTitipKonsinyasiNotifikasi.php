<?php

namespace App\Console\Commands;

use App\Services\Konsinyasi\BatasTitipNotificationService;
use Illuminate\Console\Command;

class CekBatasTitipKonsinyasiNotifikasi extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'konsinyasi:cek-batas-titip';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kirim notifikasi database untuk pengiriman konsinyasi yang melewati atau mendekati batas waktu titip';

    /**
     * Execute the console command.
     */
    public function handle(BatasTitipNotificationService $service): int
    {
        $hasil = $service->kirimNotifikasiBatasTitip();

        $this->info(sprintf(
            'Dikirim %d notifikasi lewat batas titip dan %d notifikasi mendekati batas titip.',
            $hasil['lewat'],
            $hasil['mendekati'],
        ));

        return self::SUCCESS;
    }
}
