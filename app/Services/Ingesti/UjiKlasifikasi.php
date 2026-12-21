<?php

namespace App\Services\Ingesti;

use App\Models\KataKunci;
use App\Models\Satuan;
use App\Services\Sentimen\SentimenLeksikon;
use App\Services\Teks\NormalisasiSlang;
use App\Services\Wilayah\PenentuWilayah;

/**
 * Klasifikasi satu teks untuk tombol Tes autonomus, dengan urutan yang sama seperti pengambilan konten:
 * hasil autonomus didahulukan, kamus dipakai bila autonomus tidak memberi jawaban. Tidak menyimpan apa pun.
 */
class UjiKlasifikasi
{
    public function __construct(
        private readonly PengaturanAi $pengaturan,
        private readonly KlasifikasiAi $ai,
        private readonly SentimenLeksikon $sentimen,
        private readonly NormalisasiSlang $slang,
        private readonly PenentuWilayah $wilayah,
    ) {}

    /**
     * @return array{status: string, baris: list<array{nama: string, ai: ?string, kamus: ?string, dipakai: ?string}>}
     */
    public function jalankan(string $teks): array
    {
        $baku = $this->slang->normalisasi($teks);
        $satuan = Satuan::query()->where('aktif', true)->whereNotIn('jenis', ['mabes', Satuan::INSTANSI])->orderBy('kode')->get(['id', 'kode', 'nama', 'jenis', 'path']);
        $konfigurasi = $this->pengaturan->aktif();
        $hasilAi = $konfigurasi ? $this->ai->klasifikasi(
            $konfigurasi,
            '',
            $teks,
            KataKunci::query()->whereNotNull('topik')->distinct()->orderBy('topik')->pluck('topik')->all(),
            $this->wilayah->pilihanAi($satuan, $baku),
        ) : null;

        $kamus = $this->sentimen->nilai($baku);
        $skorAi = $hasilAi['skor_sentimen'] ?? null;
        $sentimenAi = $skorAi === null ? null : $this->sentimen->dariAi($hasilAi['sentimen'] ?? null, $skorAi);
        $tulis = fn (?array $nilai) => $nilai === null ? null : ucfirst($nilai['label']).' (skor '.$nilai['skor'].')';

        $wilayahKamus = $satuan->firstWhere('id', $this->wilayah->tentukan($baku))?->nama;
        $wilayahAi = $satuan->firstWhere('kode', $hasilAi['wilayah'] ?? null)?->nama;

        return [
            'status' => match (true) {
                $konfigurasi === null => 'nonaktif',
                $hasilAi === null => 'gagal',
                default => 'ai',
            },
            'baris' => [
                ['nama' => 'Sentimen', 'ai' => $tulis($sentimenAi), 'kamus' => $tulis($kamus), 'dipakai' => $tulis($sentimenAi ?? $kamus)],
                ['nama' => 'Wilayah', 'ai' => $wilayahAi, 'kamus' => $wilayahKamus, 'dipakai' => $wilayahAi ?? $wilayahKamus],
                ['nama' => 'Topik', 'ai' => $hasilAi['topik'] ?? null, 'kamus' => null, 'dipakai' => $hasilAi['topik'] ?? null],
            ],
        ];
    }
}
