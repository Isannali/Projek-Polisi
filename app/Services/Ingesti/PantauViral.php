<?php

namespace App\Services\Ingesti;

use App\Enums\Platform;
use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Models\MetrikPostingan;
use App\Models\Pengguna;
use App\Models\SumberKonten;
use App\Notifications\IsuNotifikasi;
use App\Services\Notifikasi\NotifikasiService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Pantau viral: buka ulang postingan yang masih muda lewat tautannya, simpan riwayat angkanya, dan beri tahu
 * bila naik cepat. Pencarian kata kunci saja tidak cukup karena postingan lama terdesak hasil yang lebih baru.
 * Berita online tidak dipantau karena tidak punya angka interaksi.
 */
class PantauViral
{
    public const PLATFORM = [Platform::X, Platform::Instagram, Platform::TikTok, Platform::Facebook, Platform::YouTube, Platform::Threads];

    /** Postingan per run, supaya satu run tidak melewati batas biaya per run. */
    private const PER_RUN = 20;

    public function __construct(
        private readonly ApifySumberKonten $apify,
        private readonly IngestKonten $ingest,
        private readonly KendaliPengambilan $kendali,
        private readonly KomentarNegatif $komentar,
    ) {}

    /** @return array{dicek: int, tidak_ditemukan: int, lonjakan: int, gagal: int, komentar: int, galat: ?string} */
    public function jalankan(CarbonInterface $sekarang): array
    {
        $hasil = ['dicek' => 0, 'tidak_ditemukan' => 0, 'lonjakan' => 0, 'gagal' => 0, 'komentar' => 0, 'galat' => null];
        $isuBerubah = [];
        $diperbarui = [];

        foreach ($this->jatuhTempo($sekarang)->groupBy('platform') as $platform => $daftar) {
            $platform = Platform::from($platform);

            if (! $this->kendali->aktif($platform)) {
                continue;
            }

            $bagian = $daftar->chunk(self::PER_RUN)->values();
            $balasan = $this->apify->bukaTautanBanyak($platform, $bagian->map(fn ($k) => $k->pluck('tautan')->values()->all())->all());

            foreach ($bagian as $i => $kelompok) {
                $item = $balasan[$i];
                if ($item instanceof Throwable) {
                    report($item);
                    $hasil['gagal'] += $kelompok->count();
                    $hasil['galat'] = mb_substr($item->getMessage(), 0, 200);

                    continue;
                }

                $perId = [];
                foreach ($item as $baris) {
                    foreach ([$baris['tautan'], ...($baris['asal'] ?? [])] as $tautan) {
                        if (($id = $this->idPostingan($platform, $tautan)) !== null) {
                            $perId[$id] ??= $baris;
                        }
                    }
                }

                foreach ($kelompok as $sumber) {
                    $baru = $perId[$this->idPostingan($platform, $sumber->tautan)] ?? null;

                    if ($baru === null) {
                        // Postingan dihapus atau diprivat: catat angka terakhir supaya tidak dicoba terus-menerus.
                        $this->catat($sumber, $sekarang, false);
                        $hasil['tidak_ditemukan']++;

                        continue;
                    }

                    $lonjakan = $this->perbarui($sumber, $baru, $sekarang);
                    $hasil['dicek']++;
                    $diperbarui[] = $sumber;

                    foreach ($sumber->isu as $isu) {
                        $isuBerubah[$isu->id] = $isu;
                        if ($lonjakan) {
                            $this->beritahu($isu, $sumber);
                        }
                    }
                    $hasil['lonjakan'] += (int) $lonjakan;
                }
            }
        }

        $komentar = $this->komentar->periksa(collect($diperbarui), $sekarang);
        $hasil['komentar'] = $komentar['dicek'];
        $hasil['galat'] ??= $komentar['galat'];
        foreach ($komentar['melonjak'] as $sumber) {
            foreach ($sumber->isu as $isu) {
                $this->beritahu($isu, $sumber, 'Komentar negatif melonjak',
                    Platform::label($sumber->platform).': '.number_format((int) $sumber->komentar_negatif, 0, ',', '.')." komentar negatif pada data \"{$isu->ringkasan}\".");
            }
        }

        // Skor dan level mengikuti angka terbaru; level yang naik mengembalikan alert ke antrean verifikasi.
        foreach ($isuBerubah as $isu) {
            $this->ingest->hitungUlang($isu->refresh(), $sekarang);
        }
        if (count($isuBerubah) > 0) {
            app(\App\Services\Ews\LevelOtomatis::class)->terapkanPeringkat($sekarang);
        }

        return $hasil;
    }

    /** Postingan muda yang sudah waktunya dicek lagi: negatif dan paling lama lewat jadwal lebih dulu. */
    private function jatuhTempo(CarbonInterface $sekarang): Collection
    {
        $maks = (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('ews_pantau_maks');
        if ($maks <= 0) {
            return collect();
        }

        $calon = SumberKonten::query()
            ->whereIn('platform', array_map(fn (Platform $p) => $p->value, self::PLATFORM))
            ->where('diambil_pada', '>=', $sekarang->copy()->subDays((int) config('ews.pantau.umur_hari')))
            // Isu yang tiketnya sudah selesai semua (tertangani, ditolak, duplikat) tidak dicek lagi; dibuka kembali = dicek lagi.
            ->whereHas('isu', fn ($q) => $q->where('status_verifikasi', '<>', StatusVerifikasi::TidakRelevan->value)
                ->where(fn ($q) => $q->whereDoesntHave('tiket')
                    ->orWhereHas('tiket', fn ($t) => $t->whereNotIn('status', StatusTiket::nilaiSelesai()))))
            ->with('isu')
            ->orderByRaw("case when sentimen = 'negatif' then 0 else 1 end")
            // Di antara yang negatif, yang dinilai paling berat (skor -3) dicek lebih dulu; anggaran memotong ekornya.
            ->orderByRaw("case when sentimen = 'negatif' then skor_sentimen else 0 end")
            ->orderByDesc('engagement')
            ->get();
        // Satu kueri untuk waktu cek terakhir semua calon, bukan satu per postingan.
        $dicek = MetrikPostingan::query()->whereIn('sumber_konten_id', $calon->modelKeys())->groupBy('sumber_konten_id')
            ->selectRaw('sumber_konten_id, max(diambil_pada) as terakhir')->toBase()->pluck('terakhir', 'sumber_konten_id');

        $telat = [];
        $jatuh = $calon->filter(function (SumberKonten $sumber) use ($sekarang, $dicek, &$telat) {
            if ($sumber->tautanPublik() === null || $this->idPostingan(Platform::from($sumber->platform), $sumber->tautan) === null) {
                return false;
            }
            $terakhir = $dicek[$sumber->id] ?? null;
            // Umur dihitung dari pertama terlihat bila masuknya terlambat: postingan lama yang baru ditemukan tetap dicek tiap jam (10 Des 2026).
            $umurJam = max($sumber->diambil_pada, $sumber->created_at ?? $sumber->diambil_pada)->diffInHours($sekarang);
            // Makin muda makin sering. Toleransi 10 menit supaya jadwal per jam tidak meleset satu putaran.
            $jeda = $umurJam < 24 ? 1 : ($umurJam < 72 ? 6 : 24);
            $menit = $terakhir === null ? null : $sekarang->diffInMinutes($terakhir, true);
            $telat[$sumber->id] = $menit === null ? PHP_INT_MAX : $menit / ($jeda * 60);

            return $menit === null || $menit >= $jeda * 60 - 10;
        });

        // Dalam tingkat keparahan yang sama, yang paling lama lewat jadwal (belum pernah dicek paling depan) didahulukan;
        // interaksi hanya penentu bila sama. Urut interaksi saja membuat postingan sepi tidak dicek sampai 2 hari (9 Des 2026).
        // Negatif yang menyebut Kapolri paling depan supaya kenaikannya cepat terlihat.
        return $jatuh->sortBy(fn (SumberKonten $s) => [
            $s->sentimen === 'negatif' ? 0 : 1, $s->sentimen === 'negatif' && NotifikasiService::menyebutKapolri((string) $s->teks) ? 0 : 1,
            $s->sentimen === 'negatif' ? (int) $s->skor_sentimen : 0, -$telat[$s->id], -(int) $s->engagement,
        ])
        ->take($maks)
        ->values();
    }

    private function perbarui(SumberKonten $sumber, array $baru, CarbonInterface $sekarang): bool
    {
        $lama = ['engagement' => (int) $sumber->engagement, 'impresi' => $sumber->impresi_tersedia ? (int) $sumber->impresi : null];

        $ubah = array_filter([
            'jumlah_suka' => $baru['suka'] ?? null,
            'jumlah_komentar' => $baru['komentar'] ?? null,
            'jumlah_repost' => $baru['repost'] ?? null,
        ], fn ($nilai) => $nilai !== null);
        if ($baru['engagement_tersedia'] ?? false) {
            $ubah['engagement'] = $baru['engagement'];
        }
        if ($baru['impresi_tersedia'] ?? false) {
            $ubah += ['impresi' => $baru['impresi'], 'impresi_tersedia' => true];
        }
        $sumber->update($ubah);

        $lonjakan = $this->naikCepat($lama['engagement'], (int) $sumber->engagement, (int) config('ews.pantau.kenaikan_interaksi'))
            || ($lama['impresi'] !== null && $sumber->impresi_tersedia
                && $this->naikCepat($lama['impresi'], (int) $sumber->impresi, (int) config('ews.pantau.kenaikan_tayangan')));

        // Satu alarm per postingan dalam 6 jam.
        $lonjakan = $lonjakan && ! MetrikPostingan::where('sumber_konten_id', $sumber->id)->where('lonjakan', true)
            ->where('diambil_pada', '>', $sekarang->copy()->subHours(6))->exists();

        // Baris pertama riwayat adalah angka sebelum pengecekan, supaya kenaikannya terlihat.
        if (! MetrikPostingan::where('sumber_konten_id', $sumber->id)->exists()) {
            MetrikPostingan::create(['sumber_konten_id' => $sumber->id, 'diambil_pada' => $sumber->created_at ?? $sekarang->copy()->subMinute(),
                'impresi' => $lama['impresi'], 'engagement' => $lama['engagement']]);
        }
        $this->catat($sumber, $sekarang, $lonjakan);

        return $lonjakan;
    }

    /** Naik cepat: minimal sekian kali lipat dan tambahannya cukup besar (angka kecil yang berlipat bukan viral). */
    private function naikCepat(int $lama, int $baru, int $tambahanMinimal): bool
    {
        return $baru - $lama >= $tambahanMinimal && $baru >= $lama * (float) config('ews.pantau.kali_lipat');
    }

    private function catat(SumberKonten $sumber, CarbonInterface $sekarang, bool $lonjakan): void
    {
        MetrikPostingan::create([
            'sumber_konten_id' => $sumber->id,
            'diambil_pada' => $sekarang,
            'impresi' => $sumber->impresi_tersedia ? $sumber->impresi : null,
            'engagement' => (int) $sumber->engagement,
            'lonjakan' => $lonjakan,
        ]);
    }

    /** Command Center Mabes dan semua pengguna Polda (termasuk Command Center Polda) yang membawahi wilayah isu. */
    private function beritahu(Isu $isu, SumberKonten $sumber, ?string $judul = null, ?string $pesan = null): void
    {
        app(NotifikasiService::class)->penerimaPantau($isu)
            ->each(fn (Pengguna $p) => $p->notify(new IsuNotifikasi(
                $judul ?? 'Postingan naik cepat',
                $pesan ?? Platform::label($sumber->platform).': '.number_format((int) $sumber->engagement, 0, ',', '.')." interaksi pada data \"{$isu->ringkasan}\".",
                $isu->id,
            )));
    }

    private function idPostingan(Platform $platform, string $tautan): ?string
    {
        $pola = match ($platform) {
            Platform::X => '~/status/(\d+)~',
            Platform::Instagram => '~/(?:p|reel|tv)/([A-Za-z0-9_-]+)~',
            Platform::TikTok => '~/(?:video|photo)/(\d+)~',
            Platform::Facebook => '~(?:/(?:posts|videos|reel|permalink)/|[?&](?:story_fbid|fbid|v)=)([A-Za-z0-9]+)~',
            Platform::YouTube => '~(?:[?&]v=|youtu\.be/|/shorts/|/live/)([A-Za-z0-9_-]{6,})~',
            Platform::Threads => '~/post/([A-Za-z0-9_-]+)~',
            default => null,
        };

        return $pola !== null && preg_match($pola, $tautan, $cocok) ? $cocok[1] : null;
    }
}
