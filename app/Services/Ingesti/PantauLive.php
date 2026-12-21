<?php

namespace App\Services\Ingesti;

use App\Enums\PeranKode;
use App\Enums\Platform;
use App\Models\Pengaturan;
use App\Models\Pengguna;
use App\Models\SiaranLive;
use App\Notifications\SiaranNotifikasi;
use App\Services\Sentimen\SentimenLeksikon;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Cek apakah akun TikTok dan YouTube yang dipantau sedang live. Untuk YouTube, contoh komentar live ikut dibaca
 * dan dinilai dengan kamus sentimen. Komentar live TikTok tidak tersedia dari penyedia data.
 *
 * shortcut: live YouTube hanya terdeteksi bila ada komentar selama jendela pengambilan; ganti bila ada actor
 * yang melaporkan status live tersendiri.
 */
class PantauLive
{
    public const KUNCI = 'live.akun';

    public function __construct(
        private readonly ApifySumberKonten $apify,
        private readonly KendaliPengambilan $kendali,
        private readonly SentimenLeksikon $sentimen,
    ) {}

    /** @return array<int, array{platform: string, akun: string, tautan: string}> */
    public static function daftarAkun(): array
    {
        return Pengaturan::find(self::KUNCI)?->nilai['daftar'] ?? [];
    }

    /** Tautan profil TikTok atau kanal YouTube; selain itu null. @return array{platform: string, akun: string, tautan: string}|null */
    public static function bacaTautan(string $tautan): ?array
    {
        $tautan = trim($tautan);
        if (preg_match('~^(?:https?://)?(?:www\.)?tiktok\.com/@([A-Za-z0-9_.]{2,30})(?:/live)?/?(?:\?.*)?$~i', $tautan, $c)) {
            return ['platform' => Platform::TikTok->value, 'akun' => '@'.strtolower($c[1]), 'tautan' => 'https://www.tiktok.com/@'.strtolower($c[1])];
        }
        if (preg_match('~^(?:https?://)?(?:www\.)?youtube\.com/(@[A-Za-z0-9_.-]{3,40}|channel/UC[A-Za-z0-9_-]{20,30})(?:/(?:live|streams))?/?(?:\?.*)?$~i', $tautan, $c)) {
            return ['platform' => Platform::YouTube->value, 'akun' => str_replace('channel/', '', $c[1]), 'tautan' => 'https://www.youtube.com/'.$c[1]];
        }

        return null;
    }

    /** @return array{akun: int, live: int, baru: int, gagal: int, galat: ?string} */
    public function jalankan(CarbonInterface $sekarang): array
    {
        $hasil = ['akun' => 0, 'live' => 0, 'baru' => 0, 'gagal' => 0, 'galat' => null];
        $akun = collect(self::daftarAkun())->groupBy('platform');

        $tiktok = $akun->get(Platform::TikTok->value, collect());
        if ($tiktok->isNotEmpty() && $this->kendali->aktif(Platform::TikTok)) {
            $hasil['akun'] += $tiktok->count();
            try {
                $this->cekTikTok($tiktok->all(), $sekarang, $hasil);
            } catch (Throwable $galat) {
                $this->gagal($hasil, $tiktok->count(), $galat);
            }
        }

        $youtube = $akun->get(Platform::YouTube->value, collect());
        if ($youtube->isNotEmpty() && $this->kendali->aktif(Platform::YouTube)) {
            $hasil['akun'] += $youtube->count();
            // Satu run per kanal supaya satu kanal ramai tidak menghabiskan jatah komentar kanal lain.
            foreach ($youtube as $kanal) {
                try {
                    $this->cekYouTube($kanal, $sekarang, $hasil);
                } catch (Throwable $galat) {
                    $this->gagal($hasil, 1, $galat);
                }
            }
        }

        return $hasil;
    }

    private function gagal(array &$hasil, int $jumlah, Throwable $galat): void
    {
        report($galat);
        $hasil['gagal'] += $jumlah;
        $hasil['galat'] = mb_substr($galat->getMessage(), 0, 200);
    }

    private function cekTikTok(array $daftar, CarbonInterface $sekarang, array &$hasil): void
    {
        $baris = collect($this->apify->runMentah(Platform::TikTok, 'coregent~tiktok-live-scraper', [
            'creatorProfiles' => array_column($daftar, 'akun'), 'maxRooms' => count($daftar), 'maxTotalRooms' => count($daftar),
            'includeSummary' => false, 'includeStreamUrls' => false,
        ], count($daftar)))->keyBy(fn (array $b) => '@'.strtolower(ltrim((string) ($b['creatorUsername'] ?? ''), '@')));

        foreach ($daftar as $a) {
            $b = $baris->get($a['akun']);
            // Tanpa jawaban tegas, status tidak diketahui: jangan ditutup.
            if ($b === null || ($b['errorType'] ?? null) === 'REQUEST_FAILED') {
                $hasil['gagal']++;

                continue;
            }
            if (($b['isActive'] ?? false) !== true || empty($b['roomId'])) {
                $this->tutup($a, $sekarang);

                continue;
            }
            $this->catat($a, (string) $b['roomId'], $sekarang, $hasil, [
                'judul' => $b['liveTitle'] ?? null,
                'tautan' => $a['tautan'].'/live',
                'penonton' => is_numeric($b['viewerCount'] ?? null) ? (int) $b['viewerCount'] : null,
                'mulai_pada' => $b['startTime'] ?? null,
            ]);
        }
    }

    private function cekYouTube(array $kanal, CarbonInterface $sekarang, array &$hasil): void
    {
        $jumlah = (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('ews_live_komentar');
        $baris = collect($this->apify->runMentah(Platform::YouTube, 'coregent~youtube-live-chat-scraper', [
            'channelRefs' => [$kanal['tautan']], 'channelDiscoveryMode' => 'current_live_only', 'mode' => 'live',
            'liveCaptureDurationSecs' => (int) config('ews.live.detik_pantau'), 'maxVideosPerChannel' => 1,
            'maxMessagesPerVideo' => $jumlah, 'maxTotalItems' => $jumlah,
        ], $jumlah));

        $komentar = $baris->filter(fn (array $b) => ! empty($b['videoId']) && is_string($b['messageText'] ?? null) && $b['messageText'] !== '');
        if ($komentar->isEmpty()) {
            if ($baris->contains(fn (array $b) => ! empty($b['errorType']) || ! empty($b['error']))) {
                throw new RuntimeException('Komentar live YouTube '.$kanal['akun'].' tidak dapat diambil.');
            }
            $this->tutup($kanal, $sekarang);

            return;
        }

        $negatif = $komentar->filter(fn (array $b) => $this->sentimen->nilai($b['messageText'])['label'] === 'negatif');
        $awal = $komentar->first();
        $this->catat($kanal, (string) $awal['videoId'], $sekarang, $hasil, [
            'judul' => $awal['videoTitle'] ?? null,
            'tautan' => 'https://www.youtube.com/watch?v='.$awal['videoId'],
            'komentar_dicek' => $komentar->count(),
            'komentar_negatif' => $negatif->count(),
            'contoh_negatif' => $negatif->take(5)->map(fn (array $b) => mb_substr($b['messageText'], 0, 200))->values()->all(),
        ]);
    }

    private function catat(array $akun, string $idSiaran, CarbonInterface $sekarang, array &$hasil, array $data): void
    {
        $siaran = SiaranLive::firstOrNew(['platform' => $akun['platform'], 'id_siaran' => mb_substr($idSiaran, 0, 64)]);
        $baru = ! $siaran->exists;
        if ($baru) {
            $this->tutup($akun, $sekarang);
        }
        $mulai = rescue(fn () => ! empty($data['mulai_pada']) ? Carbon::parse($data['mulai_pada'])->setTimezone(config('app.timezone')) : null, null, false);
        $data['judul'] = isset($data['judul']) ? mb_substr((string) $data['judul'], 0, 300) : null;
        $siaran->fill(['akun' => $akun['akun'], 'terakhir_pada' => $sekarang, 'selesai_pada' => null,
            'mulai_pada' => $siaran->mulai_pada ?? $mulai ?? $sekarang] + $data)->save();

        $hasil['live']++;
        $nama = Platform::label($akun['platform']).' '.$akun['akun'];
        if ($baru) {
            $hasil['baru']++;
            $this->beritahu('Akun sedang live', $nama.($siaran->judul ? ': '.$siaran->judul : '').'.');
        }

        // Satu peringatan komentar negatif per siaran.
        $negatif = (int) $siaran->komentar_negatif;
        if ($siaran->diperingatkan_pada === null && $negatif >= (int) config('ews.live.negatif_minimal')
            && $negatif >= (float) config('ews.live.negatif_rasio') * max(1, (int) $siaran->komentar_dicek)) {
            $siaran->update(['diperingatkan_pada' => $sekarang]);
            $this->beritahu('Komentar live banyak yang negatif', $nama.": {$negatif} dari {$siaran->komentar_dicek} komentar bernada negatif.");
        }
    }

    private function tutup(array $akun, CarbonInterface $sekarang): void
    {
        SiaranLive::where('platform', $akun['platform'])->where('akun', $akun['akun'])->whereNull('selesai_pada')
            ->update(['selesai_pada' => $sekarang]);
    }

    private function beritahu(string $judul, string $pesan): void
    {
        Pengguna::query()->where('aktif', true)
            ->whereHas('penugasanPeran', fn ($q) => $q
                ->whereHas('peran', fn ($p) => $p->where('dasar', PeranKode::CommandCenter->value))
                ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>', now())))
            ->get()
            ->each(fn (Pengguna $p) => $p->notify(new SiaranNotifikasi($judul, $pesan)));
    }
}
