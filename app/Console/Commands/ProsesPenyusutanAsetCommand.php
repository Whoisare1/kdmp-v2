<?php

namespace App\Console\Commands;

use App\Models\Tenant\Entitas;
use App\Services\Finance\PenyusutanAsetService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProsesPenyusutanAsetCommand extends Command
{
    protected $signature = 'akuntansi:proses-penyusutan
                            {--tahun= : Tahun periode target (YYYY)}
                            {--bulan= : Bulan periode target (1-12)}
                            {--entitas= : ID entitas tertentu (opsional, default semua entitas aktif)}
                            {--catch-up : Lengkapi juga bulan-bulan sebelumnya yang belum disusutkan}
                            {--otomatis : Mode scheduler otomatis (proses bulan berjalan saat akhir bulan, atau catch-up hingga bulan lalu)}';

    protected $description = 'Hitung dan posting jurnal penyusutan Aset Tetap otomatis (Akuntansi V2) ke database tenant';

    public function handle(PenyusutanAsetService $service): int
    {
        $now      = Carbon::now();
        $otomatis = (bool) $this->option('otomatis');
        $catchUp  = (bool) $this->option('catch-up') || $otomatis;

        if ($this->option('tahun') || $this->option('bulan')) {
            $tahun = (int) ($this->option('tahun') ?: $now->year);
            $bulan = (int) ($this->option('bulan') ?: $now->month);
        } elseif ($otomatis) {
            // Jika tepat hari terakhir bulan ini -> susutkan sampai bulan ini;
            // selain itu -> susutkan seluruh bulan yang sudah selesai (hingga bulan kemarin).
            $target = $now->isLastOfMonth()
                ? $now->copy()
                : $now->copy()->subMonthNoOverflow();

            $tahun = $target->year;
            $bulan = $target->month;
        } else {
            $tahun = $now->year;
            $bulan = $now->month;
        }

        $bulan = max(1, min(12, $bulan));

        $entitasOpt = $this->option('entitas');
        $entities   = $entitasOpt
            ? Entitas::where('id_entitas', (int) $entitasOpt)->get()
            : Entitas::where('is_active', 1)->get();

        if ($entities->isEmpty()) {
            $this->warn('Tidak ada entitas aktif yang ditemukan.');
            return self::SUCCESS;
        }

        $modeLabel = $catchUp ? "catch-up s.d. {$bulan}/{$tahun}" : "periode {$bulan}/{$tahun}";
        $this->info("Memproses penyusutan aset tetap ({$modeLabel}) untuk {$entities->count()} entitas...");

        $totalAsetDiproses = 0;
        $totalNilai        = 0.0;
        $rows              = [];

        foreach ($entities as $entitas) {
            try {
                $res = $catchUp
                    ? $service->prosesCatchUpSampai((int) $entitas->id_entitas, $tahun, $bulan)
                    : $service->prosesPeriode((int) $entitas->id_entitas, $tahun, $bulan);

                $totalAsetDiproses += $res['diproses'];
                $totalNilai        += $res['total_nilai'];

                $rows[] = [
                    $entitas->id_entitas,
                    $entitas->nama_entitas,
                    $res['diproses'],
                    $res['dilewati'],
                    'Rp ' . number_format($res['total_nilai'], 0, ',', '.'),
                    'OK',
                ];
            } catch (\Throwable $e) {
                Log::warning("Penyusutan aset entitas #{$entitas->id_entitas} ({$bulan}/{$tahun}) gagal: " . $e->getMessage());
                $rows[] = [
                    $entitas->id_entitas,
                    $entitas->nama_entitas,
                    0,
                    0,
                    'Rp 0',
                    'Gagal: ' . $e->getMessage(),
                ];
            }
        }

        $this->table(
            ['ID', 'Entitas', 'Diproses', 'Dilewati', 'Total Penyusutan', 'Status'],
            $rows
        );
        $this->info(sprintf(
            'Selesai. Total jurnal penyusutan baru: %d (Rp %s).',
            $totalAsetDiproses,
            number_format($totalNilai, 0, ',', '.')
        ));

        return self::SUCCESS;
    }
}
