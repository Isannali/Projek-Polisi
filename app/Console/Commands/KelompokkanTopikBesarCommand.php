<?php

namespace App\Console\Commands;

use App\Models\Kejadian;
use App\Services\Ingesti\KuotaAi;
use App\Services\Ingesti\PengaturanAi;
use App\Services\Isu\TopikBesarService;
use Illuminate\Console\Command;

/**
 * Mengelompokkan kasus lama yang belum punya topik besar (semua Polda), dari yang terlama supaya kasus awal menjadi
 * bibit topik besar. Kuota harian autonomus tetap berlaku; aman diulang.
 */
class KelompokkanTopikBesarCommand extends Command
{
    protected $signature = 'ews:kelompokkan-topik-besar
        {--hari=7 : Kasus yang ada kegiatan dalam sekian hari terakhir (1 sampai 90)}
        {--maks=300 : Paling banyak kasus yang diperiksa}
        {--jalankan : Panggil autonomus dan simpan; tanpa opsi ini hanya menghitung calon}';

    protected $description = 'Kelompokkan kasus yang belum punya topik besar ke topik besar yang serupa atau sewilayah (memakai kuota autonomus).';

    public function handle(PengaturanAi $pengaturan, TopikBesarService $topikBesar): int
    {
        $hari = max(1, min(90, (int) $this->option('hari')));
        $maks = max(1, (int) $this->option('maks'));
        $calon = Kejadian::query()->whereNull('topik_besar_id')
            ->where('terakhir_pada', '>=', now()->subDays($hari))->orderBy('id')->limit($maks);
        $jumlah = (clone $calon)->count();

        if (! $this->option('jalankan')) {
            $this->info("{$jumlah} kasus tanpa topik besar dalam {$hari} hari terakhir akan diperiksa. Jalankan dengan --jalankan untuk menyimpan.");

            return self::SUCCESS;
        }

        $konfigurasi = $pengaturan->aktif();
        if (! $konfigurasi) {
            $this->error('Penilaian Autonomus tidak aktif: '.$pengaturan->alasanNonaktif().'.');

            return self::FAILURE;
        }
        $kuota = app(KuotaAi::class);
        $batas = $kuota->kuota();
        $terpakai = $kuota->pemakaianHariIni();
        $this->line('Kuota autonomus harian: '.($batas > 0 ? $batas : 'tanpa batas').', terpakai hari ini: '.$terpakai.'.');
        if ($batas > 0 && $terpakai >= $batas) {
            $this->error('Kuota autonomus harian sudah habis. Naikkan Parameter "Kuota panggilan autonomus per hari" atau jalankan lagi besok.');

            return self::FAILURE;
        }

        $hitung = ['gabung' => 0, 'baru' => 0, 'dibiarkan' => 0, 'gagal' => 0];
        $diperiksa = 0;
        $gagalBeruntun = 0;
        foreach ($calon->get() as $kasus) {
            // Kasus ini bisa sudah ditarik masuk topik besar oleh kasus sebelumnya.
            if ($kasus->refresh()->topik_besar_id !== null) {
                continue;
            }
            // Jendela pilihan dihitung dari kegiatan kasus itu sendiri, bukan dari hari ini.
            $hasil = $topikBesar->kelompokkan($kasus, $konfigurasi, $kasus->terakhir_pada);
            $hitung[$hasil]++;
            $diperiksa++;
            if ($hasil !== 'gagal') {
                $gagalBeruntun = 0;

                continue;
            }
            // Penyedia menolak terus (saldo, API key, kuota): berhenti supaya tidak membuang panggilan.
            if (++$gagalBeruntun >= 5) {
                $this->error('Penyedia autonomus gagal 5 kali berturut-turut; dihentikan. Periksa saldo dan API key di Sistem › Autonomus, lalu kuota harian.');

                break;
            }
        }

        $this->info("{$diperiksa} kasus diperiksa: {$hitung['gabung']} masuk topik besar yang ada, {$hitung['baru']} topik besar baru dibuat, {$hitung['dibiarkan']} dibiarkan, {$hitung['gagal']} tidak terjawab (kuota habis atau penyedia gagal).");

        return self::SUCCESS;
    }
}
