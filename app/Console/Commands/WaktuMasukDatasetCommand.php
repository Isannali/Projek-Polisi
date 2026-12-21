<?php

namespace App\Console\Commands;

use App\Enums\Platform;
use App\Services\Ingesti\ApifySumberKonten;
use App\Services\Ingesti\WaktuMasukDataset;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Perbaikan sekali jalan untuk data yang dibangun ulang dari dataset Apify: waktu masuk postingan dan alert dimundurkan ke
 * waktu run aslinya. Bawaannya hanya menghitung; perubahan ditulis dengan --jalankan. Membaca dataset tidak menjalankan aktor.
 */
class WaktuMasukDatasetCommand extends Command
{
    protected $signature = 'ews:waktu-masuk-dataset
        {dataset* : ID dataset, atau ID:platform bila platformnya berbeda-beda}
        {--platform= : Platform bawaan untuk ID tanpa :platform}
        {--jalankan : Tulis perubahan (tanpa ini hanya menghitung)}';

    protected $description = 'Mundurkan waktu masuk postingan dan alert hasil impor dataset ke waktu run aslinya.';

    public function handle(ApifySumberKonten $apify, WaktuMasukDataset $waktuMasuk): int
    {
        $simpan = (bool) $this->option('jalankan');
        $baris = [];
        $gagal = 0;
        foreach ($this->argument('dataset') as $arg) {
            [$id, $kode] = array_pad(explode(':', (string) $arg, 2), 2, $this->option('platform'));
            $platform = Platform::tryFrom((string) $kode);
            if (! preg_match('/\A[a-zA-Z0-9]+\z/', $id) || ! $platform) {
                $this->error("{$arg}: pakai ID dataset dan platform yang valid.");
                $gagal++;

                continue;
            }
            $waktu = $apify->waktuDataset($id);
            if ($waktu === null) {
                $this->error("{$id}: waktu dataset tidak terbaca (sudah kedaluwarsa di Apify?). Dilewati.");
                $gagal++;

                continue;
            }
            $data = $apify->bacaDataset($id, $platform, Carbon::createFromTimestamp(0));
            $hasil = $waktuMasuk->selaraskan($platform, array_column($data, 'tautan'), $waktu, $simpan);
            $baris[] = [$id, $platform->value, $waktu->copy()->timezone('Asia/Jakarta')->format('d M Y H:i'), count($data),
                $hasil['cocok'], count($data) - $hasil['cocok'], $hasil['postingan'], $hasil['alert']];
        }

        $this->table(['Dataset', 'Platform', 'Run (WIB)', 'Item', 'Cocok', 'Tak cocok', 'Postingan dimundurkan', 'Alert dimundurkan'], $baris);
        $this->info($simpan ? 'Perubahan tersimpan.' : 'Uji coba: belum ada yang diubah. Tambahkan --jalankan untuk menyimpan.');

        return $gagal > 0 ? self::FAILURE : self::SUCCESS;
    }
}
