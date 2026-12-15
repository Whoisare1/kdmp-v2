<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Tenant\Entitas;
use App\Models\Perencanaan\HasilKalkulasi;

echo "=== DATA CHECK ===" . PHP_EOL . PHP_EOL;

$entitas = Entitas::get(['id_entitas', 'nama_entitas', 'status']);
echo "Entitas (" . $entitas->count() . "):" . PHP_EOL;
$entitas->each(function($e) { 
  echo "  - ID {$e->id_entitas}: {$e->nama_entitas} (status: {$e->status})" . PHP_EOL; 
});

echo PHP_EOL . "Total Hasil Kalkulasi: " . HasilKalkulasi::count() . PHP_EOL;

$hasilSample = HasilKalkulasi::take(5)->get(['id_hasil', 'tahun', 'bulan', 'status_surplus_defisit', 'status']);
echo "Sample Hasil Kalkulasi:" . PHP_EOL;
$hasilSample->each(function($h) {
  echo "  - ID {$h->id_hasil}: {$h->tahun}/{$h->bulan} - {$h->status_surplus_defisit} ({$h->status})" . PHP_EOL;
});

$surplus = HasilKalkulasi::where('status_surplus_defisit', 'surplus')->count();
$defisit = HasilKalkulasi::where('status_surplus_defisit', 'defisit')->count();
echo PHP_EOL . "Surplus: $surplus, Defisit: $defisit" . PHP_EOL;
