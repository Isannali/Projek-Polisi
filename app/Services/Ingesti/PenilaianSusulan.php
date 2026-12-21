<?php

namespace App\Services\Ingesti;

use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Models\SumberKonten;
use App\Services\Notifikasi\NotifikasiService;
use App\Services\Sentimen\SentimenLeksikon;
use App\Services\Wilayah\PenentuWilayah;
use Illuminate\Support\Collection;

/**
 * Penilaian Autonomus untuk satu postingan yang sudah tersimpan (sentimen kosong atau dibaca ulang). Dipakai perintah
 * ews:klasifikasi-ulang dan tombol "Nilai sekarang". Menyimpan sentimen, skor, ringkasan, lokasi, topik, jejak penilaian,
 * dan wilayah alert yang masih kosong; memberi tahu pimpinan bila sentimen berubah. Tidak menghitung ulang level:
 * pemanggil melakukannya untuk alert terdampak (IngestKonten::hitungUlang lalu LevelOtomatis::terapkanPeringkat).
 */
class PenilaianSusulan
{
    public function __construct(
        private readonly KlasifikasiAi $ai,
        private readonly SentimenLeksikon $sentimen,
        private readonly PenentuWilayah $penentu,
    ) {}

    /**
     * @param  array<string, mixed>  $konfigurasi  dari PengaturanAi::aktif()
     * @param  list<string>  $topik  pilihan topik untuk prompt
     * @param  Collection<string, \App\Models\Satuan>  $satuan  satuan aktif per kode
     * @param  bool  $belum  postingan yang belum pernah dibaca (isi topik dan wilayah alert kosong)
     * @param  bool  $menunggu  postingan bersentimen kosong (bahasa asing tetap diberi nilai supaya tidak jadi calon lagi)
     * @return 'gagal'|'asing'|'sama'|'berubah'
     */
    public function nilai(SumberKonten $sumber, array $konfigurasi, array $topik, Collection $satuan, bool $belum = true, bool $menunggu = true): string
    {
        $hasil = $this->ai->klasifikasi($konfigurasi, '', (string) $sumber->teks, $topik, $this->penentu->pilihanAi($satuan, (string) $sumber->teks));
        if ($hasil === null || $hasil['skor_sentimen'] === null) {
            return 'gagal';
        }

        $baru = $this->sentimen->dariAi($hasil['sentimen'] ?? null, $hasil['skor_sentimen']);
        // Inti dan lokasi dari jawaban yang sama ikut diisi untuk postingan lama yang belum punya.
        $sumber->fill(array_filter(['ringkasan_ai' => $sumber->ringkasan_ai ?: ($hasil['ringkasan'] ?? null), 'lokasi_ai' => $sumber->lokasi_ai ?: ($hasil['lokasi'] ?? null),
            'topik' => $belum ? ($hasil['topik'] ?? null) : null]));
        $sumber->fill(IngestKonten::kolomPenilaian($hasil['penilaian'] ?? null));
        if ($belum && ($hasil['indonesia'] ?? true) === false) {
            $menunggu ? self::tulisSentimen($sumber, $baru) : $sumber->save();

            return 'asing';
        }
        // Postingan yang masuk saat autonomus gagal hanya diberi wilayah dari kamus; bila kamus meleset alertnya jatuh ke Mabes.
        // Wilayah dari penilaian susulan mengisi alert itu selama belum diverifikasi; wilayah yang sudah ada tidak ditimpa.
        $wilayahId = $belum ? ($satuan->get($hasil['wilayah'] ?? '')?->id
            ?? (filled($hasil['lokasi'] ?? null) ? $this->penentu->tentukan((string) $hasil['lokasi']) : null)) : null;
        if ($wilayahId !== null) {
            Isu::query()->whereNull('satuan_wilayah_id')->where('status_verifikasi', StatusVerifikasi::Menunggu)
                ->whereHas('mention', fn ($q) => $q->where('sumber_konten_id', $sumber->id))->update(['satuan_wilayah_id' => $wilayahId]);
        }
        if ($baru['label'] === $sumber->sentimen && (float) $baru['skor'] === (float) $sumber->skor_sentimen) {
            $sumber->save();

            return 'sama';
        }
        if (! self::tulisSentimen($sumber, $baru)) {
            return 'sama';
        }
        // Yang menunggu penilaian saat diambil baru diketahui negatif di sini.
        rescue(fn () => app(NotifikasiService::class)->beritahuKapolri($sumber));

        return 'berubah';
    }

    /**
     * Simpan sentimen hasil mesin hanya bila postingan belum dikoreksi manusia dan sentimennya masih seperti saat dibaca:
     * jawaban penyedia bisa makan puluhan detik, dan koreksi yang masuk selama itu tidak boleh ditimpa.
     * Kolom lain yang sudah diisi (jejak penilaian, ringkasan) tetap disimpan. False bila tidak ada yang ditulis.
     *
     * @param  array{label: string, skor: int|float}  $baru
     */
    public static function tulisSentimen(SumberKonten $sumber, array $baru): bool
    {
        $asal = $sumber->getOriginal('sentimen');
        $sumber->save();
        $kolom = ['sentimen' => $baru['label'], 'skor_sentimen' => $baru['skor']];
        $ditulis = SumberKonten::query()->whereKey($sumber->id)->whereDoesntHave('koreksi')
            ->when($asal === null, fn ($q) => $q->whereNull('sentimen'), fn ($q) => $q->where('sentimen', $asal))
            ->update($kolom) > 0;
        if ($ditulis) {
            $sumber->forceFill($kolom)->syncOriginal();
        }

        return $ditulis;
    }
}
