<?php

namespace App\Console\Commands;

use App\Models\TopikBesar;
use App\Services\Ingesti\PengaturanAi;
use App\Services\Isu\TopikBesarService;
use Illuminate\Console\Command;

/**
 * Menggabungkan topik besar kembar yang sudah terlanjur ada (mis. tiga topik kerusuhan Papua), semua Polda.
 * Satu panggilan autonomus per topik besar; yang lebih baru digabung ke yang lebih lama. Aman diulang.
 */
class GabungTopikBesarCommand extends Command
{
    protected $signature = 'ews:gabung-topik-besar
        {--jalankan : Panggil autonomus dan simpan; tanpa opsi ini hanya menghitung calon}';

    protected $description = 'Gabungkan topik besar yang serupa atau sewilayah dalam 7 hari terakhir (memakai kuota autonomus).';

    public function handle(PengaturanAi $pengaturan, TopikBesarService $topikBesar): int
    {
        $calon = TopikBesar::query()->where('terakhir_pada', '>=', now()->subDays(7))->orderBy('id');
        $jumlah = (clone $calon)->count();
        if (! $this->option('jalankan')) {
            $this->info("{$jumlah} topik besar dalam 7 hari terakhir akan diperiksa. Jalankan dengan --jalankan untuk menyimpan.");

            return self::SUCCESS;
        }
        $konfigurasi = $pengaturan->aktif();
        if (! $konfigurasi) {
            $this->error('Penilaian Autonomus tidak aktif: '.$pengaturan->alasanNonaktif().'.');

            return self::FAILURE;
        }

        $digabung = 0;
        $gagalBeruntun = 0;
        foreach ($calon->pluck('id') as $id) {
            // Topik ini bisa sudah terhapus karena digabung lebih dulu.
            $topik = TopikBesar::find($id);
            if ($topik === null) {
                continue;
            }
            $hasil = $topikBesar->gabungKeLama($topik, $konfigurasi, now());
            if ($hasil === true) {
                $digabung++;
                $this->line("Digabung: {$topik->judul}");
            }
            $gagalBeruntun = $hasil === null ? $gagalBeruntun + 1 : 0;
            if ($gagalBeruntun >= 5) {
                $this->error('Penyedia autonomus gagal 5 kali berturut-turut; dihentikan. Periksa saldo, API key, dan kuota harian.');

                break;
            }
        }
        $this->info("{$jumlah} topik besar diperiksa, {$digabung} digabung ke topik besar yang lebih lama.");

        return self::SUCCESS;
    }
}
