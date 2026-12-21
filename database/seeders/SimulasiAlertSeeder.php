<?php

namespace Database\Seeders;

use App\Enums\PeranKode;
use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Models\KataKunci;
use App\Models\Pengguna;
use App\Models\PenugasanPeran;
use App\Models\Peran;
use App\Models\Satuan;
use App\Models\SumberKonten;
use App\Models\Tiket;
use App\Services\Ingesti\IngestKonten;
use App\Services\Tiket\TiketService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Data simulasi UNTUK PENGEMBANGAN LOKAL: satu Supervisor dan satu Piket SPKT per Polda, serta beberapa alert
 * dengan mention nyata. Skor, level, dan ringkasan dihitung ulang oleh IngestKonten supaya konsisten.
 * Aman dijalankan ulang. Jalankan: php artisan db:seed --class=SimulasiAlertSeeder
 */
class SimulasiAlertSeeder extends Seeder
{
    // [kata kunci, kode wilayah, status, [[platform, sentimen, impresi, engagement, jam lalu, akun resmi?, teks], ...]]
    private const SKENARIO = [
        ['kapolda', 'SURABAYA', 'dikirim', [
            ['x', 'negatif', 54000, 2100, 2, false, 'Kapolda dinilai lamban menangani laporan warga di Polrestabes Surabaya'],
            ['tiktok', 'negatif', 91000, 4300, 3, false, 'Video warga protes pelayanan Polrestabes Surabaya viral'],
            ['instagram', 'negatif', 22000, 900, 5, true, 'Klarifikasi Polrestabes Surabaya atas laporan warga'],
            ['facebook', 'netral', 8000, 300, 6, false, 'Diskusi warga soal pelayanan polisi di Surabaya'],
        ]],
        ['macet', 'POLRESTA-SIDOARJO', 'menunggu', [
            ['x', 'negatif', 12000, 600, 1, false, 'Macet parah akibat penutupan jalan di Sidoarjo, polisi dinilai terlambat'],
            ['tiktok', 'netral', 30000, 1200, 2, false, 'Antrean kendaraan di Sidoarjo sejak pagi'],
        ]],
        ['polda', 'METRO-JAYA', 'dikirim', [
            ['youtube', 'negatif', 150000, 7000, 4, false, 'Polda Metro Jaya dikritik soal penanganan kasus pencurian motor'],
            ['x', 'negatif', 70000, 3500, 5, false, 'Warganet tuntut transparansi Polda Metro Jaya'],
            ['media_online', 'netral', 40000, 800, 6, false, 'Polda Metro Jaya jelaskan perkembangan kasus pencurian motor'],
            ['instagram', 'negatif', 26000, 1500, 7, true, 'Unggahan akun resmi Polda Metro Jaya dibanjiri komentar kritik'],
            ['facebook', 'negatif', 9000, 700, 8, false, 'Warga Jakarta keluhkan laporan tak ditindaklanjuti'],
        ]],
        ['polri', 'BALI', 'menunggu', [
            ['tiktok', 'positif', 18000, 2500, 1, false, 'Polisi Bali bantu turis yang kehilangan paspor'],
            ['instagram', 'positif', 9000, 800, 3, true, 'Polda Bali ramah menolong wisatawan'],
        ]],
        ['polres', 'JABAR', 'dikirim', [
            ['x', 'negatif', 33000, 1800, 2, false, 'Polres di Jawa Barat dituding menolak laporan warga'],
            ['facebook', 'negatif', 14000, 900, 4, false, 'Warga Bandung keluhkan penolakan laporan di Polres'],
            ['tiktok', 'negatif', 52000, 2600, 5, false, 'Video penolakan laporan di Polres Jawa Barat beredar'],
        ]],
        ['polres', 'POLRESTABES-SEMARANG', 'dikirim', [
            ['x', 'negatif', 41000, 1900, 2, false, 'Warga Semarang keluhkan laporan pencurian tak ditindaklanjuti Polrestabes'],
            ['tiktok', 'negatif', 63000, 3100, 3, false, 'Video antrean panjang di SPKT Polrestabes Semarang viral'],
            ['instagram', 'netral', 12000, 500, 5, true, 'Polrestabes Semarang tanggapi keluhan pelayanan SPKT'],
        ]],
        ['polri', 'POLRESTA-SURAKARTA', 'menunggu', [
            ['facebook', 'negatif', 9000, 400, 4, false, 'Warga Solo minta polisi tertibkan balap liar di malam hari'],
        ]],
        ['polsek', 'PAPUA', 'menunggu', [
            ['threads', 'netral', 4000, 150, 2, false, 'Warga Papua tanyakan jam pelayanan Polsek'],
        ]],
    ];

    public function run(IngestKonten $ingest): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('SimulasiAlertSeeder tidak boleh dijalankan di produksi.');
        }

        $this->akunPerPolda();
        $this->satuanJateng();
        $this->alert($ingest);
        $this->tiketKePolda();
    }

    /** Contoh satuan bawahan Polda Jateng beserta telepon dan kontak bagian; di produksi diisi Polda lewat Master Data. */
    private function satuanJateng(): void
    {
        $jateng = Satuan::where('kode', 'JATENG')->firstOrFail();
        $contoh = [
            ['POLRESTABES-SEMARANG', 'polrestabes', 'Polrestabes Semarang', 'Jl. Dr. Sutomo 19, Semarang', '024-8311110', -6.9932, 110.4203],
            ['POLRESTA-SURAKARTA', 'polresta', 'Polresta Surakarta', 'Jl. Adi Sucipto 2, Surakarta', '0271-712600', -7.5562, 110.8017],
        ];

        foreach ($contoh as [$kode, $jenis, $nama, $alamat, $telepon, $lintang, $bujur]) {
            $satuan = Satuan::updateOrCreate(['kode' => $kode], [
                'jenis' => $jenis, 'nama' => $nama, 'parent_id' => $jateng->id, 'path' => '', 'aktif' => true,
                'alamat' => $alamat, 'telepon' => $telepon, 'lintang' => $lintang, 'bujur' => $bujur,
            ]);
            $satuan->update(['path' => Satuan::pathUntuk($jateng, $satuan->id)]);
            $satuan->kontak()->updateOrCreate(['bagian' => 'Satreskrim'], ['telepon' => '0811-2700-'.substr((string) $satuan->id, -4)]);
        }

        $jateng->update(['telepon' => $jateng->telepon ?? '024-8411111']);
        Satuan::where('kode', 'JATIM')->whereNull('telepon')->update(['telepon' => '031-8280748']);
    }

    /** Satu tiket terkirim ke tiap Polda contoh, dibuat oleh Command Center Mabes lewat alur biasa. */
    private function tiketKePolda(): void
    {
        $cc = Pengguna::where('email', 'r3@senlert.test')->first();
        if (! $cc) {
            return;
        }

        foreach (['JATIM' => 'kapolda', 'JATENG' => 'polres'] as $kodePolda => $kata) {
            $polda = Satuan::where('kode', $kodePolda)->firstOrFail();
            $isu = Isu::query()->whereIn('satuan_wilayah_id', Satuan::denganTurunan($polda)->select('id'))
                ->whereHas('kataKunci', fn ($q) => $q->where('kata', $kata))
                ->whereNotIn('id', Tiket::whereNotNull('isu_id')->select('isu_id'))
                ->orderByDesc('skor')->first();

            if ($isu && ! Tiket::where('satuan_tujuan_id', $polda->id)->where('ringkasan', 'like', '[SIMULASI]%')->exists()) {
                app(TiketService::class)->buatDanKirim($cc, [
                    'isu_id' => $isu->id, 'satuan_tujuan_id' => $polda->id, 'tingkat_urgensi' => 'tinggi',
                    'ringkasan' => '[SIMULASI] '.$isu->ringkasan,
                ]);
            }
        }
    }

    private function akunPerPolda(): void
    {
        foreach (Satuan::where('jenis', 'polda')->get() as $polda) {
            foreach ([[PeranKode::Supervisor, 'supervisor'], [PeranKode::PiketSpkt, 'spkt']] as [$kode, $awalan]) {
                $email = $awalan.'.'.strtolower($polda->kode).'@senlert.test';

                $pengguna = Pengguna::updateOrCreate(['email' => $email], [
                    'nama' => $kode->label().' '.$polda->nama,
                    'satuan_id' => $polda->id,
                    'password' => Hash::make(AkunLokalSeeder::SANDI),
                    'aktif' => true,
                    'harus_ganti_sandi' => false,
                ]);

                PenugasanPeran::updateOrCreate([
                    'pengguna_id' => $pengguna->id,
                    'peran_id' => Peran::where('kode', $kode->value)->firstOrFail()->id,
                    'cakupan_satuan_id' => $polda->id,
                ]);
            }
        }
    }

    private function alert(IngestKonten $ingest): void
    {
        $sekarang = now();

        foreach (self::SKENARIO as $no => [$kata, $kodeWilayah, $status, $posting]) {
            $wilayah = Satuan::where('kode', $kodeWilayah)->first();
            $kataKunci = KataKunci::where('kata', $kata)->first();

            if (! $wilayah || ! $kataKunci) {
                continue;
            }

            foreach ($posting as $i => [$platform, $sentimen, $impresi, $engagement, $jamLalu, $resmi, $teks]) {
                // Satu alert per postingan, seperti hasil pengambilan konten sekarang.
                $isu = Isu::firstOrCreate(
                    ['kata_kunci_id' => $kataKunci->id, 'satuan_wilayah_id' => $wilayah->id, 'catatan_awal' => "simulasi-{$no}-{$i}"],
                    ['ringkasan' => '-', 'level' => 'rendah', 'faktor' => [], 'status_verifikasi' => StatusVerifikasi::Menunggu],
                );

                $sumber = SumberKonten::updateOrCreate(['hash_konten' => "sim-{$no}-{$i}"], [
                    'platform' => $platform,
                    'tautan' => "https://contoh.test/{$platform}/sim-{$no}-{$i}",
                    'akun' => $resmi ? 'akun_resmi_'.strtolower($kodeWilayah) : 'warga_'.$i,
                    'teks' => $teks,
                    'impresi' => $impresi,
                    'impresi_tersedia' => true,
                    'engagement' => $engagement,
                    'sentimen' => $sentimen,
                    'skor_sentimen' => ['negatif' => -2, 'netral' => 0, 'positif' => 2][$sentimen],
                    'topik' => $kataKunci->topik, // sama dengan pengambilan nyata: nama kategori, bukan kata kunci
                    'diambil_pada' => $sekarang->copy()->subHours($jamLalu),
                ]);

                $isu->mention()->updateOrCreate(['sumber_konten_id' => $sumber->id], [
                    'jenis' => ['lonjakan', 'tag', 'reply', 'komentar'][$i % 4],
                    'akun_resmi_satuan_id' => $resmi ? $wilayah->id : null,
                ]);

                $ingest->hitungUlang($isu, $sekarang);

                if ($status === 'dikirim') {
                    $isu->update(['status_verifikasi' => StatusVerifikasi::Dikirim, 'diverifikasi_pada' => $sekarang]);
                }
            }
        }
    }
}
