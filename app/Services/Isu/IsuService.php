<?php

namespace App\Services\Isu;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\PeranKode;
use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Satuan;
use App\Notifications\IsuNotifikasi;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Verifikasi isu oleh Operator (PRD bagian 5 fase 2–3, R2). Operator tidak menutup tiket.
 */
class IsuService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Antrean Operator: isu Tinggi dan Kritis yang belum diverifikasi (PRD 5 fase 2.3).
     */
    public function antrean(?Builder $dasar = null): Builder
    {
        // $dasar: isu yang boleh dilihat pengguna (CakupanTiket::isu); tanpa itu antrean nasional.
        return ($dasar ?? Isu::query())
            ->negatif()
            ->where('status_verifikasi', StatusVerifikasi::Menunggu->value)
            ->whereIn('level', [LevelIsu::Tinggi->value, LevelIsu::Kritis->value]);
    }

    /**
     * Operator mengirim isu lolos pemeriksaan ke Command Center sebagai early warning (R2 poin 3).
     */
    public function kirimEarlyWarning(Isu $isu, Pengguna $aktor, ?string $catatan = null, ?string $rekomendasi = null): Isu
    {
        $this->pastikanOperator($aktor);
        $this->pastikanMenunggu($isu);
        if (! $isu->negatif()) {
            throw new \DomainException('Sentimen positif dan netral cukup diketahui, tidak perlu dikirim sebagai peringatan dini.');
        }

        return DB::transaction(function () use ($isu, $aktor, $catatan, $rekomendasi) {
            // Kunci baris lalu cek ulang: kiriman ganda atau "tidak relevan" serentak tidak boleh saling menimpa.
            Isu::query()->lockForUpdate()->findOrFail($isu->id);
            $this->pastikanMenunggu($isu->refresh());
            $sebelum = ['status_verifikasi' => $isu->status_verifikasi->value];

            $isu->alasanPerubahan = 'Diteruskan sebagai early warning'.(filled($catatan) ? ': '.$catatan : '');
            $isu->olehPerubahan = $aktor->id;
            $isu->update([
                'status_verifikasi' => StatusVerifikasi::Dikirim,
                'catatan_awal' => $catatan,
                'rekomendasi_awal' => $rekomendasi,
                'diverifikasi_oleh' => $aktor->id,
                'diverifikasi_pada' => now(),
            ]);

            $this->audit->catat($aktor, 'isu.early_warning', 'isu', $isu->id, $sebelum, ['status_verifikasi' => StatusVerifikasi::Dikirim->value]);

            $this->beritahuCommandCenter($isu);

            return $isu->refresh();
        });
    }

    /**
     * Early warning langsung muncul di notifikasi Command Center aktif yang cakupannya memuat wilayah isu:
     * Command Center Mabes selalu, Command Center Polda hanya untuk isu di Polda dan jajarannya.
     */
    public function beritahuCommandCenter(Isu $isu, string $judul = 'Early warning baru', ?string $pesan = null, bool $pembuatTiket = false): void
    {
        $pesan ??= "Data \"{$isu->ringkasan}\" level {$isu->level->label()} menunggu tiket.";
        // $pembuatTiket: ikutkan peran berdasar Supervisor (termasuk peran Polda) yang berhak membuat tiket, dengan aturan cakupan yang sama.
        $idPeran = Peran::all()->filter(fn (Peran $p) => $p->dasar === PeranKode::CommandCenter
            || ($pembuatTiket && $p->dasar === PeranKode::Supervisor && in_array(Hak::TiketBuat->value, $p->daftarHak(), true)))->pluck('id');
        $path = $isu->satuanWilayah?->path;
        $idCakupan = Satuan::query()->where('jenis', 'mabes')
            ->when($path, fn ($q) => $q->orWhereRaw('? LIKE path || \'%\'', [$path]))->pluck('id');

        Pengguna::query()
            ->where('aktif', true)
            ->whereHas('penugasanPeran', fn ($q) => $q->whereIn('peran_id', $idPeran)->whereIn('cakupan_satuan_id', $idCakupan)
                ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>', now())))
            ->get()
            ->each(fn (Pengguna $p) => $p->notify(new IsuNotifikasi($judul, $pesan, $isu->id)));
    }

    /**
     * Operator menandai isu tidak relevan. Alasan wajib (R2 poin 4).
     */
    public function tandaiTidakRelevan(Isu $isu, Pengguna $aktor, string $alasan): Isu
    {
        $this->pastikanOperator($aktor);
        $this->pastikanMenunggu($isu);

        if (trim($alasan) === '') {
            throw new DomainException('Data yang tidak relevan wajib disertai alasan.');
        }

        return DB::transaction(function () use ($isu, $aktor, $alasan) {
            // Kunci baris lalu cek ulang: respon yang dibuat serentak tidak boleh tertimpa menjadi tidak relevan.
            Isu::query()->lockForUpdate()->findOrFail($isu->id);
            $this->pastikanMenunggu($isu->refresh());
            $sebelum = ['status_verifikasi' => $isu->status_verifikasi->value];

            $isu->alasanPerubahan = 'Tidak relevan: '.$alasan;
            $isu->olehPerubahan = $aktor->id;
            $isu->update([
                'status_verifikasi' => StatusVerifikasi::TidakRelevan,
                'alasan_tidak_relevan' => $alasan,
                'diverifikasi_oleh' => $aktor->id,
                'diverifikasi_pada' => now(),
            ]);

            $this->audit->catat($aktor, 'isu.tidak_relevan', 'isu', $isu->id, $sebelum, ['status_verifikasi' => StatusVerifikasi::TidakRelevan->value]);

            return $isu->refresh();
        });
    }

    /**
     * Koreksi manusia: sentimen yang belum dinilai atau dinilai positif/netral diubah menjadi negatif (alasan wajib,
     * berat 1 ringan sampai 3 berat). Gerbang tiket tidak berubah: setelah negatif, level dihitung dan tiket terbuka.
     * Hasil asli Autonomus (penilaian_ai) tidak ditimpa; koreksi disimpan di koreksi_sentimen dan audit.
     */
    public function koreksiKeNegatif(Isu $isu, Pengguna $aktor, string $alasan, int $berat): Isu
    {
        if (! $aktor->punyaHak(Hak::IsuKoreksiSentimen)) {
            throw new AuthorizationException('Peran Anda tidak punya hak mengoreksi sentimen.');
        }
        if (trim($alasan) === '') {
            throw new DomainException('Koreksi sentimen wajib disertai alasan.');
        }
        if (! in_array($berat, [1, 2, 3], true)) {
            throw new DomainException('Berat koreksi harus ringan, jelas, atau berat.');
        }

        $sumberDikoreksi = DB::transaction(function () use ($isu, $aktor, $alasan, $berat) {
            // Kunci baris lalu cek ulang: dua koreksi serentak atau koreksi yang didahului tiket tidak boleh lolos.
            $terkunci = Isu::query()->lockForUpdate()->findOrFail($isu->id);
            if ($terkunci->status_verifikasi === StatusVerifikasi::TidakRelevan) {
                throw new DomainException('Sentimen yang sudah ditandai tidak relevan tidak bisa dikoreksi.');
            }
            if ($terkunci->tiket()->exists()) {
                throw new DomainException('Sentimen ini sudah punya tiket, tidak bisa dikoreksi.');
            }
            $sebelum = $terkunci->statusSentimen();
            if ($sebelum === 'negatif') {
                throw new DomainException('Sentimen ini sudah negatif.');
            }

            $daftar = $terkunci->sumber()->where(fn ($q) => $q->whereNull('sumber_konten.sentimen')->orWhere('sumber_konten.sentimen', '!=', 'negatif'))->get(['sumber_konten.*']);
            foreach ($daftar as $sumber) {
                \App\Models\KoreksiSentimen::create(['sumber_konten_id' => $sumber->id, 'isu_id' => $terkunci->id, 'dari_sentimen' => $sumber->sentimen,
                    'dari_skor' => $sumber->sentimen === null ? null : $sumber->skor_sentimen, 'ke_skor' => -$berat, 'alasan' => $alasan, 'oleh_id' => $aktor->id]);
                $sumber->update(['sentimen' => 'negatif', 'skor_sentimen' => -$berat]);
            }
            $this->audit->catat($aktor, 'isu.koreksi_negatif', 'isu', $terkunci->id, ['status_sentimen' => $sebelum], ['status_sentimen' => 'negatif', 'skor' => -$berat, 'alasan' => $alasan]);

            return $daftar;
        });

        // Seperti penilaian susulan: pimpinan diberi tahu bila menyebut Kapolri, lalu skor dan peringkat level dihitung.
        $sumberDikoreksi->each(fn ($sumber) => rescue(fn () => app(\App\Services\Notifikasi\NotifikasiService::class)->beritahuKapolri($sumber)));
        $mulai = now();
        app(\App\Services\Ingesti\IngestKonten::class)->hitungUlang($isu->refresh(), $mulai);
        app(\App\Services\Ews\LevelOtomatis::class)->terapkanPeringkat($mulai);

        return $isu->refresh();
    }

    /**
     * Operator menilai sekarang satu postingan yang belum dinilai Autonomus (hanya yang masuk hari ini, WIB), sekali per
     * postingan. Hanya memakai penyedia Autonomus (kuota dan batas biaya harian tetap berlaku), tidak pernah Apify.
     * Mengembalikan status sentimen alert sesudah penilaian.
     */
    public function nilaiSekarang(Isu $isu, Pengguna $aktor): string
    {
        if (! $aktor->punyaHak(Hak::IsuNilaiSekarang)) {
            throw new AuthorizationException('Peran Anda tidak punya hak menilai sentimen sekarang.');
        }
        if ($isu->status_verifikasi === StatusVerifikasi::TidakRelevan || $isu->tiket()->exists()) {
            throw new DomainException('Sentimen yang sudah ditandai tidak relevan atau sudah bertiket tidak dinilai ulang.');
        }
        if ($isu->statusSentimen() !== 'belum_dinilai') {
            throw new DomainException('Hanya sentimen yang belum dinilai Autonomus yang bisa dinilai sekarang.');
        }

        $tanpaTeks = false;
        $sumber = $isu->postinganUntukNilaiSekarang()->orderByDesc('sumber_konten.engagement')->orderBy('sumber_konten.id')
            ->lazy()->first(function (\App\Models\SumberKonten $calon) use (&$tanpaTeks): bool {
                if (\App\Services\Ingesti\KlasifikasiAi::punyaTeksUntukPenilaian($calon->teks)) {
                    return true;
                }
                $tanpaTeks = true;

                return false;
            });
        if (! $sumber && $tanpaTeks) {
            throw new DomainException('Postingan tidak punya teks yang bisa dinilai. Buka postingan sumber untuk meninjaunya.');
        }
        if (! $sumber) {
            throw new DomainException('Tidak ada postingan masuk hari ini yang masih bisa dinilai sekarang (tiap postingan hanya sekali). Gunakan Koreksi ke negatif bila memang negatif.');
        }

        $pengaturan = app(\App\Services\Ingesti\PengaturanAi::class);
        $konfigurasi = $pengaturan->aktif();
        if (! $konfigurasi) {
            throw new DomainException('Penilaian Autonomus tidak aktif: '.$pengaturan->alasanNonaktif().'. Gunakan Koreksi ke negatif bila memang negatif.');
        }

        // Klaim satu percobaan secara atomik: klik ganda serentak hanya satu yang lolos.
        if (\App\Models\SumberKonten::query()->whereKey($sumber->id)->whereNull('nilai_sekarang_pada')->update(['nilai_sekarang_pada' => now()]) === 0) {
            throw new DomainException('Postingan ini sedang atau sudah dinilai.');
        }

        $topik = \App\Models\KataKunci::query()->whereNotNull('topik')->distinct()->orderBy('topik')->pluck('topik')->all();
        $satuan = Satuan::query()->where('aktif', true)->whereNotIn('jenis', ['mabes', Satuan::INSTANSI])
            ->orderBy('kode')->get(['id', 'kode', 'nama', 'jenis', 'path'])->keyBy('kode');
        $hasil = app(\App\Services\Ingesti\PenilaianSusulan::class)->nilai($sumber, $konfigurasi, $topik, $satuan);
        if ($hasil === 'gagal') {
            throw new DomainException('Autonomus belum bisa menilai sekarang (kuota habis atau penyedia sedang gagal). Gunakan Koreksi ke negatif bila postingan ini jelas negatif.');
        }

        $mulai = now();
        app(\App\Services\Ingesti\IngestKonten::class)->hitungUlang($isu->refresh(), $mulai);
        app(\App\Services\Ews\LevelOtomatis::class)->terapkanPeringkat($mulai);
        if ($hasil === 'asing') {
            $this->sisihkanOlehSistem([$sumber->id], 'Konten berbahasa asing (dinilai autonomus).');
        }
        $isu->refresh();
        $status = $isu->status_verifikasi === StatusVerifikasi::TidakRelevan ? 'tidak_relevan' : $isu->statusSentimen();
        $this->audit->catat($aktor, 'isu.nilai_sekarang', 'isu', $isu->id, ['sentimen' => null], ['sentimen' => $sumber->fresh()->sentimen, 'status_sentimen' => $status]);

        return $status;
    }

    /**
     * Sistem menyisihkan alert yang masih menunggu, belum bertiket, dan seluruh postingannya ada di $idSumber: ditandai
     * tidak relevan dengan alasan tercatat, tanpa menghapus data. Dengan $jalankan false hanya menghitung.
     *
     * @param  list<int>  $idSumber
     */
    public function sisihkanOlehSistem(array $idSumber, string $alasan, bool $jalankan = true): int
    {
        if ($idSumber === []) {
            return 0;
        }
        $calon = Isu::query()->where('status_verifikasi', StatusVerifikasi::Menunggu)->whereDoesntHave('tiket')
            ->whereHas('sumber', fn ($q) => $q->whereIn('sumber_konten.id', $idSumber))
            ->whereDoesntHave('sumber', fn ($q) => $q->whereNotIn('sumber_konten.id', $idSumber));
        if (! $jalankan) {
            return $calon->count();
        }
        // Query update tidak memicu event model, jadi riwayat status disisipkan massal di sini (dari selalu Menunggu).
        $id = (clone $calon)->toBase()->pluck('isu.id');
        $jumlah = $calon->update(['status_verifikasi' => StatusVerifikasi::TidakRelevan, 'alasan_tidak_relevan' => $alasan, 'diverifikasi_pada' => now()]);
        foreach ($id->chunk(500) as $bagian) {
            DB::table('isu_status_riwayat')->insert($bagian->map(fn ($i) => [
                'isu_id' => $i, 'dari' => StatusVerifikasi::Menunggu->value, 'ke' => StatusVerifikasi::TidakRelevan->value,
                'alasan' => \Illuminate\Support\Str::limit('Tidak relevan: '.$alasan, 300, ''), 'oleh_id' => null, 'dicatat_pada' => now(),
            ])->all());
        }
        if ($jumlah > 0) {
            $this->audit->catat(null, 'isu.tidak_relevan', 'isu', null, null, ['jumlah' => $jumlah, 'alasan' => $alasan]);
        }

        return $jumlah;
    }

    /** Wilayah manual menggantikan hasil penentuan otomatis; nilai lama dan baru dicatat di audit. */
    public function tetapkanWilayah(Isu $isu, Satuan $satuan, Pengguna $aktor): Isu
    {
        $this->pastikanOperator($aktor);
        $sebelum = ['satuan_wilayah_id' => $isu->satuan_wilayah_id];
        $isu->update(['satuan_wilayah_id' => $satuan->id]);
        $this->audit->catat($aktor, 'isu.wilayah', 'isu', $isu->id, $sebelum, ['satuan_wilayah_id' => $satuan->id]);

        return $isu;
    }

    private function pastikanOperator(Pengguna $aktor): void
    {
        if (! $aktor->punyaHak(Hak::IsuVerifikasi)) {
            throw new AuthorizationException('Peran Anda tidak punya hak memverifikasi data.');
        }
    }

    private function pastikanMenunggu(Isu $isu): void
    {
        if ($isu->status_verifikasi !== StatusVerifikasi::Menunggu) {
            throw new DomainException('Data sudah diverifikasi dan tidak dapat diubah lagi.');
        }
    }
}
