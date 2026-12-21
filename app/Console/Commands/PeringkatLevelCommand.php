<?php

namespace App\Console\Commands;

use App\Services\Ews\LevelOtomatis;
use Illuminate\Console\Command;

/**
 * Level data negatif dari peringkat skor nasional (LevelOtomatis::terapkanPeringkat): semua Polda dan yang tanpa wilayah.
 * Putaran pengambilan menjalankannya sendiri; perintah ini untuk melihat pembagiannya, atau menerapkannya tanpa
 * menunggu putaran berikutnya (tanpa notifikasi). Tanpa --jalankan tidak ada yang disimpan.
 */
class PeringkatLevelCommand extends Command
{
    protected $signature = 'ews:peringkat-level {--jalankan : Simpan level hasil peringkat}
        {--hitung-ulang : Bersama --jalankan: hitung ulang skor semua data dengan rumus yang berlaku dulu (tanpa notifikasi)}';

    protected $description = 'Hitung level data negatif dari peringkat skor nasional; tanpa --jalankan tidak menyimpan apa pun.';

    public function handle(LevelOtomatis $level): int
    {
        $jalankan = (bool) $this->option('jalankan');
        if ($jalankan && $this->option('hitung-ulang')) {
            $this->info($level->terapkanKeSemua(diam: true).' data skor atau levelnya berubah.');
        }
        $hasil = $level->terapkanPeringkat(jalankan: $jalankan);
        $this->table(['Level', 'Jumlah', 'Skor terkecil'], array_map(fn (string $l, int $n) => [$l, $n, $hasil['batas'][$l] ?? '-'], array_keys($hasil['per_level']), $hasil['per_level']));
        $this->info("{$hasil['jumlah']} data negatif; {$hasil['berubah']} ".($jalankan ? 'levelnya diubah.' : 'akan berubah level (belum disimpan, pakai --jalankan).'));

        return self::SUCCESS;
    }
}
