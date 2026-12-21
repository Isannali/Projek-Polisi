<?php

namespace App\Services\Ingesti;

use App\Console\Commands\IngestKontenCommand;
use App\Models\PengambilanLog;
use App\Models\Satuan;
use App\Models\SumberKonten;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Kesehatan pengambilan data yang terlihat pengguna: siklus berhasil terakhir, keterlambatan, dan irama nyata 24 jam. */
class StatusPengambilan
{
    public const KUNCI_STATUS_AI = 'ews.ai.status';

    public function intervalMenit(): int
    {
        return config('ews.sumber.driver') === 'apify' ? app(JadwalApify::class)->intervalMenit() : (int) config('ews.interval_jam') * 60;
    }

    /**
     * Waktu data terakhir masuk: SAS menyimpan konten (created_at) atau siklus berhasil, bukan waktu terbit postingan (diambil_pada);
     * postingan baru terbit tidak berarti pengambilan berjalan.
     */
    public function dataTerakhir(): ?CarbonInterface
    {
        $terakhir = PengambilanLog::whereIn('status', ['berhasil', 'sebagian'])->whereNotNull('selesai')
            ->latest('selesai')->orderByDesc('id')->lazy(20)->first(fn (PengambilanLog $log) => ! $log->hanyaKuota());

        return collect([SumberKonten::max('created_at'), $terakhir?->selesai])
            ->filter()->map(fn ($waktu) => Carbon::parse($waktu))->max()?->setTimezone('Asia/Jakarta');
    }

    public function terakhirBerhasil(): ?CarbonInterface
    {
        $nilai = Cache::get(IngestKontenCommand::KUNCI_HEARTBEAT);

        return is_string($nilai) ? Carbon::parse($nilai) : null;
    }

    /**
     * Pengambilan yang sedang berjalan atau menunggu giliran, untuk banner dan bilah kemajuan; null bila tidak ada.
     * Log baru terisi di akhir siklus, jadi kemajuan hanya perkiraan: waktu berjalan dibanding median 10 siklus terakhir.
     *
     * @return array{mulai: ?CarbonInterface, perkiraan_detik: int}|null
     */
    public function berjalan(): ?array
    {
        $penarikan = app(PenarikanSegera::class);
        if (! $penarikan->sibuk()) {
            return null;
        }
        $mulai = $penarikan->logBerjalan()->latest('mulai')->value('mulai');
        $durasi = PengambilanLog::whereIn('status', ['berhasil', 'sebagian'])->whereNotNull('selesai')->latest('mulai')->limit(10)->get(['mulai', 'selesai'])
            ->map(fn (PengambilanLog $log) => (int) $log->mulai->diffInSeconds($log->selesai))->filter(fn (int $d) => $d > 0)->sort()->values();

        return [
            'mulai' => $mulai ? Carbon::parse($mulai) : null,
            'perkiraan_detik' => max(60, min(1800, $durasi->isEmpty() ? 300 : $durasi[intdiv($durasi->count(), 2)])),
        ];
    }

    /** Terisi bila siklus berhasil terakhir lebih tua dari 2x interval; null bila sehat atau belum pernah ada. */
    public function terlambat(): ?array
    {
        $terakhir = $this->terakhirBerhasil();
        // Minimal 2 jam: satu putaran penuh butuh waktu sebelum dianggap terlambat.
        $batasMenit = max(120, 2 * $this->intervalMenit());

        if ($terakhir === null || $terakhir->diffInMinutes(now()) <= $batasMenit) {
            return null;
        }

        return ['sejak' => $terakhir, 'menit' => (int) $terakhir->diffInMinutes(now())];
    }

    /** @return array{total: int, berhasil: int} siklus terjadwal dan rutin dalam 24 jam terakhir, dari pengambilan_log. */
    public function irama24Jam(): array
    {
        $log = PengambilanLog::query()->where('mulai', '>=', now()->subDay())->whereIn('pemicu', ['terjadwal', 'rutin'])->get(['status', 'per_platform']);

        return ['total' => $log->count(), 'berhasil' => $log->whereIn('status', ['berhasil', 'sebagian'])->reject(fn (PengambilanLog $l) => $l->hanyaKuota())->count()];
    }

    /**
     * Penanda di sidebar: hasil putaran otomatis tiap jam (terjadwal/rutin). Hanya membaca; tidak memicu pengambilan.
     * Bagian putaran selesai di-cache per log terakhir dan cakupan; "berjalan" tidak.
     *
     * @return array{terakhir: ?array, riwayat: list<array{mulai: CarbonInterface, baru: int, status: string}>, berjalan: bool, berikutnya: CarbonInterface}
     */
    public function ringkasanJam(?Satuan $polda): array
    {
        $selesai = fn () => PengambilanLog::query()->whereIn('pemicu', ['terjadwal', 'rutin'])->whereIn('status', ['berhasil', 'sebagian', 'gagal']);
        $idTerakhir = $selesai()->max('id');
        $bagian = Cache::remember("ews.ringkasan-jam.{$idTerakhir}.".($polda?->id ?? 'mabes'), 600, function () use ($selesai, $idTerakhir, $polda) {
            $log = $idTerakhir ? PengambilanLog::find($idTerakhir) : null;
            $terakhir = null;

            if ($log) {
                $rentang = [$log->mulai, $log->selesai ?? $log->mulai];
                // Ambil cepat bukan bagian pengambilan tiap jam.
                $posting = fn () => SumberKonten::query()->whereBetween('created_at', $rentang)->where(fn ($q) => $q->whereNull('asal')->orWhere('asal', '!=', 'cepat'));
                // Dari catatan putaran itu sendiri, bukan jendela waktu: Scrap Now atau pengambilan lain yang berjalan bersamaan ikut tersimpan di jendela itu.
                $hitung = collect($log->per_platform ?? [])->map(fn ($p) => (int) ($p['baru'] ?? 0));
                $hitung['facebook'] = ($hitung['facebook'] ?? 0) + ($hitung['facebook_group'] ?? 0);
                $gagal = collect($log->per_platform ?? [])->filter(fn ($p) => ($p['gagal'] ?? 0) > 0)->keys()->all();

                $terakhir = [
                    'mulai' => $log->mulai->toIso8601String(), 'selesai' => $log->selesai?->toIso8601String(), 'status' => $log->status, 'total' => (int) $log->baru, 'duplikat' => (int) $log->duplikat,
                    'gagal' => $gagal,
                    'platform' => collect([['tiktok', 'TikTok', 'tiktok'], ['instagram', 'Instagram', 'instagram'], ['facebook', 'Facebook', 'facebook'], ['youtube', 'YouTube', 'youtube'],
                        ['x', 'X', 'x'], ['threads', 'Threads', 'threads'], ['media_online', 'Media online', 'newspaper']])
                        ->map(fn (array $p) => ['kode' => $p[0], 'label' => $p[1], 'jumlah' => (int) ($hitung[$p[0]] ?? 0), 'ikon' => $p[2]])->all(),
                    // shortcut: wilayah masih dihitung dari jendela waktu (bisa ikut menghitung Scrap Now yang bersamaan), jadi dibatasi total; catat per satuan di log bila perlu tepat.
                    'wilayah' => $polda ? min((int) $log->baru, $posting()->whereHas('isu', fn ($q) => $q->whereIn('satuan_wilayah_id', Satuan::denganTurunan($polda)->select('id')))->count()) : null,
                ];
            }

            return [
                'terakhir' => $terakhir,
                'riwayat' => $selesai()->latest('id')->limit(3)->get(['mulai', 'selesai', 'baru', 'status'])
                    ->map(fn (PengambilanLog $l) => ['mulai' => $l->mulai->toIso8601String(), 'baru' => (int) $l->baru, 'status' => $l->status])->all(),
            ];
        });

        // Cache menyimpan teks saja (serializable_classes=false membuat objek Carbon rusak), waktu dibentuk ulang di sini.
        $waktu = fn (?string $iso) => $iso ? Carbon::parse($iso) : null;
        if ($bagian['terakhir']) {
            $bagian['terakhir']['mulai'] = $waktu($bagian['terakhir']['mulai']);
            $bagian['terakhir']['selesai'] = $waktu($bagian['terakhir']['selesai']);
        }
        $bagian['riwayat'] = array_map(fn (array $r) => ['mulai' => $waktu($r['mulai'])] + $r, $bagian['riwayat']);

        return $bagian + ['berjalan' => app(PenarikanSegera::class)->sibuk(), 'berikutnya' => app(JadwalApify::class)->slotBerikutnya()];
    }

    /** Status klasifikasi autonomus di proses pengambilan terakhir: ['aktif' => bool, 'alasan' => ?string, 'waktu' => string]. */
    public function statusAi(): ?array
    {
        $nilai = Cache::store('database')->get(self::KUNCI_STATUS_AI);

        return is_array($nilai) ? $nilai : null;
    }

    public function catatStatusAi(?string $alasanNonaktif): void
    {
        Cache::store('database')->forever(self::KUNCI_STATUS_AI, ['aktif' => $alasanNonaktif === null, 'alasan' => $alasanNonaktif, 'waktu' => now()->toIso8601String()]);
    }
}
