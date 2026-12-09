<?php

namespace App\Services\Gudang;

use App\Models\Pengguna;
use App\Notifications\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class KedaluwarsaNotificationService
{
    public const HARI_PERINGATAN = 30;

    public function kirimNotifikasiBatch(): array
    {
        $hariIni = now()->startOfDay();
        $batasSegera = $hariIni->copy()->addDays(self::HARI_PERINGATAN)->toDateString();
        $tanggalHariIni = $hariIni->toDateString();

        $batches = DB::table('stok_batch as sb')
            ->join('gudang as g', 'g.id_gudang', '=', 'sb.id_gudang')
            ->join('master_barang as mb', 'mb.id_barang', '=', 'sb.id_barang')
            ->leftJoin('satuan as s', 's.id', '=', 'mb.id_satuan_dasar')
            ->join('barang_per_koperasi as bpk', function ($join): void {
                $join->on('bpk.id_entitas', '=', 'g.id_entitas')
                    ->on('bpk.id_barang', '=', 'sb.id_barang')
                    ->where('bpk.lacak_batch', true);
            })
            ->where('sb.qty_on_hand', '>', 0)
            ->whereNotNull('sb.tanggal_kedaluwarsa')
            ->where('sb.tanggal_kedaluwarsa', '<=', $batasSegera)
            ->select([
                'sb.id_batch',
                'sb.kode_batch',
                'sb.tanggal_kedaluwarsa',
                'sb.qty_on_hand',
                'sb.id_barang',
                'g.id_entitas',
                'g.nama_gudang',
                'mb.nama_barang',
                's.kode_satuan',
            ])
            ->orderBy('sb.tanggal_kedaluwarsa')
            ->get();

        if ($batches->isEmpty()) {
            return ['kedaluwarsa' => 0, 'mendekati' => 0];
        }

        $penerimaPerEntitas = Pengguna::query()
            ->whereIn('id_entitas', $batches->pluck('id_entitas')->unique()->all())
            ->where('is_active', true)
            ->whereHas('peran', fn ($query) => $query->whereIn('kode', ['admin_gudang', 'manajer']))
            ->get()
            ->groupBy('id_entitas');

        $sudahDikirim = DB::table('notifications')
            ->whereNull('read_at')
            ->where('created_at', '>=', now()->subHours(24))
            ->whereIn(DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.type'))"), [
                'batch_kedaluwarsa',
                'batch_mendekati_kedaluwarsa',
            ])
            ->select([
                'notifiable_id',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.type')) AS notif_type"),
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.id_batch')) AS id_batch"),
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.id_entitas')) AS id_entitas"),
            ])
            ->get()
            ->map(fn ($row) => "{$row->notifiable_id}_{$row->notif_type}_{$row->id_batch}_{$row->id_entitas}")
            ->flip();

        $jumlahKedaluwarsa = 0;
        $jumlahMendekati = 0;

        foreach ($batches as $batch) {
            $penerima = $penerimaPerEntitas->get((int) $batch->id_entitas, collect());
            if ($penerima->isEmpty()) {
                continue;
            }

            $tglKedaluwarsa = Carbon::parse($batch->tanggal_kedaluwarsa)->startOfDay();
            $sudahLewat = $tglKedaluwarsa->lt($hariIni);

            $type = $sudahLewat ? 'batch_kedaluwarsa' : 'batch_mendekati_kedaluwarsa';
            $kodeBatch = $batch->kode_batch ?: 'Batch #'.$batch->id_batch;
            $satuan = $batch->kode_satuan ? ' '.$batch->kode_satuan : '';
            $qtyFormatted = $this->formatQty((string) $batch->qty_on_hand);
            $tglFormatted = $tglKedaluwarsa->format('d M Y');

            if ($sudahLewat) {
                $title = "Barang Kedaluwarsa: {$batch->nama_barang}";
                $message = "{$kodeBatch} di {$batch->nama_gudang} sudah kedaluwarsa pada {$tglFormatted} dengan sisa {$qtyFormatted}{$satuan}. Segera pisahkan atau catat kerusakan barang.";
                $url = route('gudang.batch.index', ['status' => 'kedaluwarsa']);
            } else {
                $sisaHari = (int) $hariIni->diffInDays($tglKedaluwarsa);
                $keteranganHari = $sisaHari === 0 ? 'hari ini' : "dalam {$sisaHari} hari";
                $title = "Mendekati Kedaluwarsa: {$batch->nama_barang}";
                $message = "{$kodeBatch} di {$batch->nama_gudang} akan kedaluwarsa {$keteranganHari} ({$tglFormatted}) dengan sisa {$qtyFormatted}{$satuan}.";
                $url = route('gudang.batch.index', ['status' => 'segera']);
            }

            $notifikasi = new AppNotification(
                title: $title,
                message: $message,
                url: $url,
                data: [
                    'type' => $type,
                    'sumber' => 'gudang_batch_kedaluwarsa',
                    'id_entitas' => (int) $batch->id_entitas,
                    'id_barang' => (int) $batch->id_barang,
                    'id_batch' => (int) $batch->id_batch,
                    'tanggal_kedaluwarsa' => $tglKedaluwarsa->toDateString(),
                    'qty_on_hand' => (string) $batch->qty_on_hand,
                ],
            );

            foreach ($penerima as $pengguna) {
                $kunci = "{$pengguna->id}_{$type}_{$batch->id_batch}_{$batch->id_entitas}";
                if (isset($sudahDikirim[$kunci])) {
                    continue;
                }

                $pengguna->notify($notifikasi);
                $sudahDikirim[$kunci] = true;

                if ($sudahLewat) {
                    $jumlahKedaluwarsa++;
                } else {
                    $jumlahMendekati++;
                }
            }
        }

        return [
            'kedaluwarsa' => $jumlahKedaluwarsa,
            'mendekati' => $jumlahMendekati,
            'tanggal_cek' => $tanggalHariIni,
        ];
    }

    private function formatQty(string $qty): string
    {
        return rtrim(rtrim(number_format((float) $qty, 4, ',', '.'), '0'), ',');
    }
}
