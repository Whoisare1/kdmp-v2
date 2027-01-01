<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Master\ItemKomoditas;
use App\Models\Master\MasterKomoditas;
use App\Models\Pendataan\PotensiProduksiPetani;
use App\Models\Pendataan\SurveiPertanyaanKomoditas;
use App\Models\Pendataan\SurveiRespon;
use App\Models\Pendataan\SurveiSesi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class WaitingItemController extends Controller
{
    /**
     * Kelompokkan item waiting ke master yang sudah ada atau buatkan master baru.
     */
    public function assign(Request $request, ItemKomoditas $itemKomoditas): RedirectResponse
    {
        $itemKomoditas->load('masterKomoditas');
        if (! $itemKomoditas->masterKomoditas?->isLainnyaMaster()) {
            return redirect()
                ->route('master.item-komoditas.index')
                ->with('info', "Item \"{$itemKomoditas->nama}\" sudah dikelompokkan ke master {$itemKomoditas->masterKomoditas?->nama}.");
        }

        $validator = Validator::make($request->all(), [
            'nama' => ['required', 'string', 'max:100', 'not_regex:/\//'],
            'satuan_standar' => ['required', 'string', 'in:kg,pcs'],
            'mode' => ['required', 'in:existing,new_master'],
            'id_master_komoditas' => [
                'required_if:mode,existing',
                'nullable',
                'exists:master_komoditas,id',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if ($request->input('mode') !== 'existing' || ! $value) {
                        return;
                    }
                    $candidate = MasterKomoditas::find($value);
                    if ($candidate && $candidate->isLainnyaMaster()) {
                        $fail('Pilih kelompok master yang valid (bukan "Lainnya").');
                    }
                },
            ],
            'new_master_kategori_id' => ['required_if:mode,new_master', 'nullable', 'exists:kategori_komoditas,id'],
            'new_master_nama' => [
                'required_if:mode,new_master',
                'nullable',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if ($request->input('mode') !== 'new_master') {
                        return;
                    }
                    if (mb_strtolower(trim((string) $value)) === 'lainnya') {
                        $fail('Nama master baru tidak boleh "Lainnya".');
                    }
                },
            ],
        ], [
            'nama.required' => 'Nama item komoditas wajib diisi.',
            'nama.not_regex' => 'Nama item hanya boleh berisi 1 item saja (dilarang menggunakan tanda "/").',
            'id_master_komoditas.required_if' => 'Pilih kelompok master tujuan.',
            'new_master_kategori_id.required_if' => 'Pilih kategori untuk master baru.',
            'new_master_nama.required_if' => 'Nama master baru wajib diisi.',
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('master.item-komoditas.index')
                ->withErrors($validator)
                ->withInput(array_merge($request->all(), ['waiting_item_id' => $itemKomoditas->id]));
        }

        $validated = $validator->validated();
        $cleanNama = trim((string) $validated['nama']);
        $originalItemId = $itemKomoditas->id;
        $originalNama = $itemKomoditas->nama;
        $createdNewMaster = false;

        $result = DB::transaction(function () use (
            $itemKomoditas,
            $validated,
            $cleanNama,
            $originalItemId,
            $originalNama,
            &$createdNewMaster
        ) {
            if ($validated['mode'] === 'new_master') {
                $hadMaster = MasterKomoditas::query()
                    ->where('id_kategori', (int) $validated['new_master_kategori_id'])
                    ->excludeLainnya()
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower(trim((string) $validated['new_master_nama']))])
                    ->exists();

                $targetMaster = MasterKomoditas::findOrCreateByNama(
                    (int) $validated['new_master_kategori_id'],
                    (string) $validated['new_master_nama']
                );
                $createdNewMaster = ! $hadMaster;
            } else {
                $targetMaster = MasterKomoditas::with('kategori')->findOrFail((int) $validated['id_master_komoditas']);
            }

            $targetMaster->loadMissing('kategori');

            $duplicate = ItemKomoditas::query()
                ->where('id_master_komoditas', $targetMaster->id)
                ->where('id', '!=', $itemKomoditas->id)
                ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($cleanNama)])
                ->first();

            if ($duplicate) {
                $this->mergeIntoExistingItem($itemKomoditas, $duplicate);
                $finalItem = $duplicate->fresh(['masterKomoditas.kategori']);
            } else {
                $itemKomoditas->update([
                    'id_master_komoditas' => $targetMaster->id,
                    'nama' => $cleanNama,
                    'satuan_standar' => $validated['satuan_standar'],
                    'is_active' => true,
                ]);
                $finalItem = $itemKomoditas->fresh(['masterKomoditas.kategori']);
            }

            $this->syncSurveiSnapshots($originalItemId, $originalNama, $finalItem, $targetMaster);
            MasterKomoditas::pruneEmptyLainnya();

            return [$finalItem, $targetMaster];
        });

        /** @var ItemKomoditas $finalItem */
        /** @var MasterKomoditas $targetMaster */
        [$finalItem, $targetMaster] = $result;
        $prefix = $createdNewMaster
            ? "Master baru \"{$targetMaster->nama}\" dibuat dan item "
            : 'Item ';

        return redirect()
            ->route('master.item-komoditas.index')
            ->with('status', "{$prefix}\"{$finalItem->nama}\" berhasil dikelompokkan ke master \"{$targetMaster->nama}\" ({$targetMaster->kategori?->nama}).");
    }

    /**
     * Hapus item antrean "Lainnya" beserta relasi sementaranya bila tidak valid.
     */
    public function destroy(ItemKomoditas $itemKomoditas): RedirectResponse
    {
        $itemKomoditas->load('masterKomoditas');
        if (! $itemKomoditas->masterKomoditas?->isLainnyaMaster()) {
            return redirect()
                ->route('master.item-komoditas.index')
                ->with('info', 'Hanya item yang masih berada di antrean "Lainnya" yang dapat dihapus dari blok peringatan.');
        }

        $nama = $itemKomoditas->nama;
        DB::transaction(function () use ($itemKomoditas): void {
            $itemKomoditas->potensiProduksi()->delete();
            $itemKomoditas->pertanyaanKomoditas()->delete();
            $itemKomoditas->delete();
            MasterKomoditas::pruneEmptyLainnya();
        });

        return redirect()
            ->route('master.item-komoditas.index')
            ->with('status', "Item antrean \"{$nama}\" berhasil dihapus.");
    }

    /**
     * Gabungkan item antrean ke item existing yang namanya sama pada master tujuan.
     */
    private function mergeIntoExistingItem(ItemKomoditas $source, ItemKomoditas $target): void
    {
        $sourcePotensi = PotensiProduksiPetani::where('item_komoditas_id', $source->id)->get();
        foreach ($sourcePotensi as $row) {
            $existsOnTarget = PotensiProduksiPetani::where('petani_id', $row->petani_id)
                ->where('item_komoditas_id', $target->id)
                ->exists();

            if ($existsOnTarget) {
                $row->delete();
            } else {
                $row->update(['item_komoditas_id' => $target->id]);
            }
        }

        SurveiPertanyaanKomoditas::where('item_komoditas_id', $source->id)
            ->update(['item_komoditas_id' => $target->id]);

        $source->delete();
    }

    /**
     * Perbarui snapshot respon survei yang masih mencatat master "Lainnya".
     */
    private function syncSurveiSnapshots(
        int $sourceItemId,
        string $originalNama,
        ItemKomoditas $targetItem,
        MasterKomoditas $targetMaster
    ): void {
        $responses = SurveiRespon::where('jenis', SurveiSesi::JENIS_KOMODITAS)->get();

        foreach ($responses as $respon) {
            $snapshot = $respon->data_snapshot;
            if (! is_array($snapshot)) {
                continue;
            }

            $changed = false;
            foreach (['komoditas', 'pertanyaan'] as $bucket) {
                if (empty($snapshot[$bucket]) || ! is_array($snapshot[$bucket])) {
                    continue;
                }

                foreach ($snapshot[$bucket] as $idx => $entry) {
                    if ((int) ($entry['item_komoditas_id'] ?? 0) !== $sourceItemId) {
                        continue;
                    }

                    $snapshot[$bucket][$idx]['item_komoditas_id'] = $targetItem->id;
                    $snapshot[$bucket][$idx]['nama_item'] = $targetItem->nama;
                    $snapshot[$bucket][$idx]['nama_master'] = $targetMaster->nama;
                    $snapshot[$bucket][$idx]['nama_kategori'] = $targetMaster->kategori?->nama;
                    $changed = true;
                }
            }

            if (! $changed) {
                continue;
            }

            $ringkasan = $respon->ringkasan;
            if ($originalNama !== $targetItem->nama && is_string($ringkasan)) {
                $ringkasan = Str::limit(str_replace($originalNama, $targetItem->nama, $ringkasan), 255);
            }

            $respon->update([
                'data_snapshot' => $snapshot,
                'ringkasan' => $ringkasan,
            ]);
        }
    }
}
