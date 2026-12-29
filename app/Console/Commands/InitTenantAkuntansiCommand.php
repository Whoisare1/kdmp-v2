<?php

namespace App\Console\Commands;

use App\Models\Tenant\Entitas;
use App\Services\CpanelDatabaseService;
use App\Services\TenantAkuntansiService;
use Illuminate\Console\Command;

class InitTenantAkuntansiCommand extends Command
{
    protected $signature = 'akuntansi:init-tenants
                            {id_entitas? : ID Entitas tertentu (opsional)}
                            {--test-cpanel : Uji koneksi cPanel UAPI Token saja tanpa mengubah database}';
    protected $description = 'Generate dan inisialisasi database fisik akuntansi terpisah per entitas (mendukung lokal & cPanel UAPI)';

    public function handle(): int
    {
        if ($this->option('test-cpanel')) {
            if (! CpanelDatabaseService::isConfigured()) {
                $this->error('cPanel UAPI belum dikonfigurasi. Isi CPANEL_HOST, CPANEL_USER, dan CPANEL_API_TOKEN di .env.');
                return self::FAILURE;
            }

            $this->info('Menguji koneksi cPanel UAPI ke ' . CpanelDatabaseService::baseUrl() . ' ...');
            try {
                $databases = CpanelDatabaseService::listDatabases();
                $this->info('✅ Koneksi cPanel UAPI BERHASIL! User DB target: ' . CpanelDatabaseService::dbUser());
                $this->line('Database MySQL yang terdeteksi di cPanel (' . count($databases) . '):');
                foreach ($databases as $db) {
                    $this->line("  - {$db}");
                }
                return self::SUCCESS;
            } catch (\Throwable $e) {
                $this->error('❌ Koneksi cPanel UAPI GAGAL: ' . $e->getMessage());
                return self::FAILURE;
            }
        }

        if (CpanelDatabaseService::isConfigured()) {
            $this->info('Mode cPanel UAPI AKTIF (' . CpanelDatabaseService::baseUrl() . ', user DB: ' . CpanelDatabaseService::dbUser() . ')');
        }

        $idEntitas = $this->argument('id_entitas');

        if ($idEntitas) {
            $entities = Entitas::where('id_entitas', $idEntitas)->get();
            if ($entities->isEmpty()) {
                $this->error("Entitas dengan ID {$idEntitas} tidak ditemukan.");
                return self::FAILURE;
            }
        } else {
            $entities = Entitas::all();
        }

        $this->info("Memulai inisialisasi database fisik akuntansi untuk {$entities->count()} entitas...");

        $rows = [];
        foreach ($entities as $entitas) {
            $this->line("Proses Entitas [ID: {$entitas->id_entitas}] {$entitas->nama_entitas}...");

            try {
                $dbName = TenantAkuntansiService::provisionTenantDatabase($entitas);
                $rows[] = [
                    'id'       => $entitas->id_entitas,
                    'kode'     => $entitas->kode_entitas,
                    'nama'     => $entitas->nama_entitas,
                    'database' => $dbName,
                    'status'   => '✅ Sukses',
                ];
            } catch (\Throwable $e) {
                $rows[] = [
                    'id'       => $entitas->id_entitas,
                    'kode'     => $entitas->kode_entitas,
                    'nama'     => $entitas->nama_entitas,
                    'database' => TenantAkuntansiService::resolveDatabaseName($entitas),
                    'status'   => '❌ Gagal: ' . $e->getMessage(),
                ];
            }
        }

        $this->table(['ID', 'Kode', 'Nama Entitas', 'Database Fisik', 'Status'], $rows);
        $this->info("Inisialisasi database akuntansi selesai.");

        return self::SUCCESS;
    }
}
