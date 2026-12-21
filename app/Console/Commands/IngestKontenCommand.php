<?php

namespace App\Console\Commands;

use App\Enums\Hak;
use App\Enums\Platform;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use App\Models\Isu;
use App\Models\KataKunci;
use App\Models\PengambilanLog;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Notifications\PengambilanNotifikasi;
use App\Services\Ingesti\AmbilCepat;
use App\Services\Ingesti\ApifyBudget;
use App\Services\Ingesti\ApifySumberKonten;
use App\Services\Ingesti\GoogleNewsSumberKonten;
use App\Services\Ingesti\IngestKonten;
use App\Services\Ingesti\JadwalApify;
use App\Services\Ingesti\PemetaKataKunci;
use App\Services\Ingesti\KendaliPengambilan;
use App\Services\Ingesti\PenarikanSegera;
use App\Services\Konfigurasi\ParameterService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class IngestKontenCommand extends Command
{
    /** Kunci cache untuk waktu siklus pengambilan terakhir yang berhasil (dipantau ews:cek-kesehatan). */
    public const KUNCI_HEARTBEAT = 'ews.ingest.terakhir';

    public const KUNCI_MANUAL = 'ews.ingest.manual.menunggu';
    /** Siklus per jam berhenti mengulang setelah sekian menit, supaya selesai sebelum siklus berikutnya. */
    public const BATAS_MENIT_SIKLUS = 35;

    /** Id kata kunci bila Scrap Now diminta dari satu isu; kosong berarti siklus rutin biasa. */
    public const KUNCI_MANUAL_KATA = 'ews.ingest.manual.kata';

    /** Penanda ['polda' => kode|null] bila putaran manual hanya mencari mention akun resmi (Mention base). */
    public const KUNCI_MANUAL_MENTION = 'ews.ingest.manual.mention';

    /** Penanda [kode platform => [url]] bila putaran manual hanya membaca postingan dari tautan yang ditempel (Ambil data sekarang > Tautan). */
    public const KUNCI_MANUAL_TAUTAN = 'ews.ingest.manual.tautan';

    /** Salinan waktu permintaan dan kata kunci Scrap Now yang tidak ikut dihapus saat siklus selesai, untuk laporan di halaman. */
    public const KUNCI_MANUAL_DIMINTA = 'ews.ingest.manual.diminta';

    /** Id postingan yang cocok dengan frasa Specific terakhir (baru dan yang sudah tersimpan), untuk rangkuman di kotak hasil. */
    public const KUNCI_MANUAL_HASIL = 'ews.ingest.manual.hasil';

    public const KUNCI_HISTORIS = 'ews.ingest.historis.menunggu';

    protected $signature = 'ews:ingest
        {--rutin : Jalankan semua kata kunci aktif pada semua platform beraktor, sesuai wilayah pengambilan}
        {--terjadwal : Cegah lebih dari satu putaran rutin berhasil per jam WIB}
        {--manual : Jalankan satu putaran jika ada permintaan Scrap Now}
        {--historis : Jalankan satu permintaan pengambilan tanggal historis yang menunggu}
        {--cepat= : ID sesi ambil cepat (dibuat dari tombol Ambil data sekarang berbatas waktu)}
        {--dataset= : ID dataset pengambilan data yang sudah tersedia}
        {--platform= : Platform dataset pengambilan data}
        {--kata= : Kata kunci terdaftar, untuk dataset atau tarik data lampau}
        {--hari= : Jumlah hari ke belakang (1-90), untuk impor dataset (bawaan 1) atau tarik data lampau bersama --rutin}';

    protected $description = 'Ambil konten untuk kata kunci aktif, hitung skor, dan perbarui isu.';

    public function handle(IngestKonten $ingest, ApifySumberKonten $apify, JadwalApify $jadwal, KendaliPengambilan $kendali): int
    {
        if ($this->option('cepat') !== null) {
            return $this->jalankanCepat((string) $this->option('cepat'), $ingest, $apify, $kendali);
        }

        if ($this->option('manual') && (! $this->option('rutin') || $this->option('terjadwal'))) {
            $this->error('Opsi --manual hanya untuk putaran rutin di luar jadwal.');

            return self::INVALID;
        }

        if ($this->option('rutin') && $this->option('dataset') !== null) {
            $this->error('Opsi --rutin tidak dapat digabung dengan --dataset.');

            return self::INVALID;
        }

        if ($this->option('terjadwal') && (! $this->option('rutin') || $this->option('dataset') !== null)) {
            $this->error('Opsi --terjadwal hanya dapat digunakan bersama --rutin.');

            return self::INVALID;
        }

        $lampau = $this->option('rutin') && $this->option('hari') !== null;
        $hari = filter_var($this->option('hari') ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 90]]);
        $kataLampau = $lampau && $this->option('kata') !== null
            ? KataKunci::query()->where('aktif', true)->where('kata', trim((string) $this->option('kata')))->first()
            : null;
        if ($this->option('hari') !== null && $this->option('dataset') === null
            && (! $lampau || $this->option('terjadwal') || $this->option('manual') || $hari === false
                || ($this->option('kata') !== null && ! $kataLampau))) {
            $this->error('Tarik data lampau: gunakan --rutin --hari=1..90 tanpa --terjadwal/--manual; --kata harus kata kunci aktif.');

            return self::INVALID;
        }

        if ($this->option('historis') && ($this->option('rutin') || $this->option('manual') || $this->option('terjadwal') || $this->option('dataset') !== null || $this->option('platform') !== null || $this->option('kata') !== null || $this->option('hari') !== null)) {
            $this->error('Opsi --historis berjalan sendiri dan tidak dapat digabung dengan pengambilan lain.');

            return self::INVALID;
        }

        // Jeda hanya menahan pengambilan baru. Permintaan Scrap Now tetap menunggu sampai jeda selesai.
        if ($this->option('dataset') === null && ($sampai = $kendali->dijedaSampai())) {
            $this->info('Pengambilan dijeda sampai '.$sampai->setTimezone('Asia/Jakarta')->format('H:i').' WIB; permintaan dilewati.');

            return self::SUCCESS;
        }

        if ($this->option('dataset') !== null) {
            $id = (string) $this->option('dataset');
            $platform = Platform::tryFrom((string) $this->option('platform'));
            $kata = KataKunci::where('kata', trim((string) $this->option('kata')))->first();
            if (! preg_match('/\A[a-zA-Z0-9]+\z/', $id) || ! $platform || ! $kata || $hari === false) {
                $this->error('Gunakan ID dataset, platform yang valid, kata kunci terdaftar, dan rentang 1–90 hari.');

                return self::INVALID;
            }
            // Kunci siklus yang sama dengan putaran rutin; tanpa transaksi luar karena penghitung kuota harian
            // ikut tersimpan lewat koneksi DB yang sama (rollback menghapusnya) dan dedup membuat impor ulang aman.
            $lock = Cache::lock('ews.ingest.siklus', 7500);
            if (! $lock->get()) {
                $this->warn('Putaran pengambilan lain sedang berjalan; permintaan ini dilewati.');

                return self::SUCCESS;
            }
            try {
                $sekarang = now();
                $data = $apify->bacaDataset($id, $platform, $sekarang->copy()->subDays($hari));
                $hasil = PengambilanLog::catat('dataset', fn () => $ingest->jalankan($sekarang, $kata, [$platform->value => $data], [$platform]));
                // Waktu masuk = waktu run dataset, bukan waktu impor, supaya periode tidak menumpuk di hari impor (QC 15 Des 2026).
                if ($waktuRun = $apify->waktuDataset($id)) {
                    app(\App\Services\Ingesti\WaktuMasukDataset::class)->selaraskan($platform, array_column($data, 'tautan'), $waktuRun);
                }
            } finally {
                $lock->release();
            }
        } elseif ($this->option('historis')) {
            return $this->jalankanHistoris($ingest, $apify, $kendali);
        } else {
            if ($this->option('platform') !== null || ($this->option('kata') !== null && ! $lampau)) {
                $this->error('Opsi platform dan kata hanya berlaku dengan --dataset.');

                return self::INVALID;
            }

            $slot = $this->option('terjadwal') ? $jadwal->slotSaatIni() : null;
            if ($this->option('terjadwal') && $slot === null) {
                $this->info('Belum waktunya slot pengambilan data; permintaan dilewati.');

                return self::SUCCESS;
            }
            $lock = Cache::lock('ews.ingest.siklus', 7500);
            if (! $lock->get()) {
                // Slot sengaja tidak ditandai: jadwal memeriksanya tiap menit, jadi putaran jam ini menyusul setelah siklus lain selesai.
                $this->warn('Putaran pengambilan lain sedang berjalan; permintaan ini dilewati.');

                return self::SUCCESS;
            }

            try {
                // Penanda permintaan baru dibuang setelah log "berjalan" tertulis (awal $siklus): bila dibuang di sini, halaman
                // yang dimuat sebelum log itu ada membaca "tidak ada pengambilan" dan tidak memantau hasilnya.
                $permintaan = $this->option('manual') ? Cache::get(self::KUNCI_MANUAL) : null;
                if ($this->option('manual') && ! $permintaan) {
                    return self::SUCCESS;
                }
                $kataManual = $this->option('manual') ? Cache::pull(self::KUNCI_MANUAL_KATA) : null;
                $mentionManual = $this->option('manual') ? Cache::pull(self::KUNCI_MANUAL_MENTION) : null;
                $tautanManual = $this->option('manual') ? Cache::pull(self::KUNCI_MANUAL_TAUTAN) : null;

                if ($this->option('terjadwal') && Cache::get('ews.ingest.rutin.slot.dicoba') === $slot) {
                    $this->info("Putaran rutin slot {$slot} WIB sudah dicoba; pengambilan dilewati.");

                    return self::SUCCESS;
                }

                if ($this->option('rutin')) {
                    if (config('ews.sumber.driver') !== 'apify') {
                        $this->error('Putaran rutin memerlukan driver pengambilan data.');

                        return self::FAILURE;
                    }

                    $platforms = array_values(array_filter($this->platformRutin(), $kendali->aktif(...)));
                    if ($platforms === []) {
                        $this->error('Putaran rutin tidak menemukan platform beraktor.');

                        return self::FAILURE;
                    }
                    // Per isu (Scrap Now) dan tarik data lampau dengan --kata mengambil satu kata kunci; lainnya semua kata kunci aktif.
                    // Frasa Specific (kelompok "khusus") sengaja nonaktif supaya tidak ikut putaran rutin, jadi diterima di sini.
                    $diminta = $kataLampau ?? ($kataManual && ! $mentionManual ? KataKunci::query()->where(fn ($q) => $q->where('aktif', true)->orWhere('kelompok', 'khusus'))->find($kataManual) : null);
                    $khusus = $diminta?->kelompok === 'khusus';
                    // Siklus biasa: kata kunci diambil bergiliran per kelompok dan diulang sampai "Postingan baru per jam"
                    // benar-benar tersimpan. Tahap 1 meminta 1 hasil per kata per platform; bila semua kata sudah dicoba dan
                    // target belum tercapai, tahap 2 meminta "Hasil per kata kunci per platform". Berhenti juga bila anggaran
                    // memotong atau batas waktu siklus habis. Scrap Now per isu dan tarik data lampau hanya memakai tahap 2.
                    $rutinBiasa = ! $diminta && ! $lampau && ! $mentionManual;
                    $parameter = app(ParameterService::class);
                    $maksItem = max(1, (int) $parameter->nilai('apify_maks_item'));
                    $tahap = $rutinBiasa ? array_values(array_unique([1, $maksItem])) : [$maksItem];
                    $target = (int) $parameter->nilai('ews_baru_per_jam');
                    $perPutaran = max(1, intdiv($target, count($platforms)));
                    // Jadwal tema (bila diisi di menu Kata kunci): 12 kata jam ini = inti + tema jam itu + giliran. Jam dari slot WIB.
                    $kataTema = $this->option('terjadwal') && $rutinBiasa && $slot !== null
                        ? app(\App\Services\Ingesti\JadwalTema::class)->kataJam((int) explode('-', $slot)[3]) : null;
                    $daftarKata = $diminta ? collect([$diminta]) : ($mentionManual ? collect() : ($kataTema ?? $this->kataRutin($lampau ? 1 : null)));
                    if ($daftarKata->isEmpty() && ! $mentionManual) {
                        $this->error('Putaran rutin tidak menemukan kata kunci aktif.');

                        return self::FAILURE;
                    }
                    // Kueri hanya berisi kata kunci. Pembatasan wilayah dilakukan IngestKonten setelah konten diambil (cakupan).
                    $cakupan = app(ParameterService::class)->wilayahPengambilan();
                    if ($cakupan !== null && ! Satuan::query()->whereIn('kode', $cakupan)->exists()) {
                        $this->error('Wilayah pengambilan '.implode(', ', $cakupan).' belum ada di Master Data; putaran rutin dihentikan.');

                        return self::FAILURE;
                    }
                    $lookback = $lampau ? $hari * 24 : (int) config('ews.sumber.rutin_lookback_jam', 36);
                    $kataInstagram = KataKunci::query()->where('aktif', true)->where('kata', 'polda')->first();
                    // Selain pencarian kata kunci, tiap siklus mengambil postingan akun resmi Instagram: akun pusat (Kapolri,
                    // akun Mabes di Master data) selalu, akun Polda dalam wilayah pengambilan bergiliran. Jumlah akun per siklus
                    // mengikuti "Hasil per kata kunci per platform" supaya tetap satu run dalam batas kredit.
                    // Scrap Now per isu dan tarik data lampau hanya mencari satu kata kunci; akun resmi dilewati.
                    $akunInstagram = $kataInstagram && in_array(Platform::Instagram, $platforms, true) && ! $kataManual && ! $lampau && ! $mentionManual
                        ? \App\Services\Ingesti\GiliranPlatform::akunInstagram($cakupan, max(1, intdiv($maksItem, 2))) : [];
                    $instagram = $akunInstagram !== [];
                    $pencarian = $platforms;
                    if ($mentionManual && ($mentionManual['platform'] ?? null)) {
                        $pencarian = array_values(array_filter($pencarian, fn (Platform $p) => $p->value === $mentionManual['platform']));
                    }
                    // Mention akun resmi (@handle) hanya di siklus terjadwal; tiap putaran akunnya bergiliran (parameter mention_akun_per_putaran).
                    $kataMention = ($this->option('terjadwal') && $rutinBiasa) || $mentionManual ? KataKunci::query()->where('kelompok', 'Sistem')->where('kata', config('ews.mention.kata'))->first() : null;
                    // Kapolri dicari tiap siklus terjadwal di semua platform aktif, di luar rotasi kata kunci (kata kunci sistem).
                    $kataKapolri = $this->option('terjadwal') && $rutinBiasa ? KataKunci::query()->where('kelompok', 'Sistem')->where('kata', config('ews.mention.kapolri_kata'))->first() : null;
                    // Mention base manual: semua akun pilihan sekali jalan, tanpa giliran jadwal.
                    $akunMention = ! $kataMention ? [] : ($mentionManual
                        ? \App\Services\Ingesti\GiliranPlatform::akunMentionManual($mentionManual['polda'] ?? null)
                        : \App\Services\Ingesti\GiliranPlatform::akunMention($cakupan, (int) $parameter->nilai('mention_akun_per_putaran')));
                    if ($this->option('terjadwal')) {
                        Cache::put('ews.ingest.rutin.slot.dicoba', $slot, now()->addHours(26));
                    }
                    // Siklus terjadwal: semua platform tetap diambil, tetapi jatah kredit konten jam ini dibagi per platform dan
                    // kata kunci diurutkan menurut label negatif dari Autonomus. Scrap Now dan pengambilan lain tidak dibatasi begini.
                    $kataBerbayar = $daftarKata;
                    $jatahPlatform = null;
                    if ($this->option('terjadwal') && $rutinBiasa) {
                        $kataBerbayar = \App\Services\Ingesti\GiliranPlatform::urutkanKata($daftarKata, now());
                        $jamUsd = \App\Services\Ingesti\ApifyBudget::jatahJamUsd() * (float) config('ews.anggaran.konten');
                        // Berita dari RSS gratis tidak memakai kredit, jadi tidak ikut dibagi.
                        $berbayar = config('ews.sumber.berita_rss') ? array_values(array_filter($pencarian, fn (Platform $p) => $p !== Platform::MediaOnline)) : $pencarian;
                        $jatahPlatform = \App\Services\Ingesti\GiliranPlatform::jatahUsd(\App\Services\Ingesti\GiliranPlatform::bobot($berbayar, now()), $jamUsd);
                    }
                    $pemicu = $lampau ? 'lampau' : ($this->option('manual') ? 'manual' : ($this->option('terjadwal') ? 'terjadwal' : 'rutin'));
                    $sekarang = now();
                    $kataDicoba = collect();
                    $beritaRss = (bool) config('ews.sumber.berita_rss') && ! $mentionManual && in_array(Platform::MediaOnline, $pencarian, true);
                    if ($beritaRss) {
                        $pencarian = array_values(array_filter($pencarian, fn (Platform $platform) => $platform !== Platform::MediaOnline));
                    }
                    // Putaran biasa hanya meminta berita sejak satu jam sebelum siklus berhasil terakhir (paling sedikit dua jam,
                    // untuk berita yang telat diindeks Google); putaran yang terlewat otomatis tertutup jendela yang lebih lebar.
                    $terakhir = $rutinBiasa ? Cache::get(self::KUNCI_HEARTBEAT) : null;
                    $sejakBerita = $sekarang->copy()->subHours($lookback);
                    if ($terakhir) {
                        $sejakBerita = $sejakBerita->max($sekarang->copy()->subHours(2)->min(Carbon::parse($terakhir)->subHour()));
                    }
                    $siklus = function () use ($ingest, $apify, $kendali, $sekarang, $kataMention, $kataKapolri, $akunMention,$daftarKata, $kataInstagram, $instagram, $pencarian, $lookback, $cakupan, $akunInstagram, $tahap, $rutinBiasa, $target, $perPutaran, $beritaRss, $sejakBerita, $kataBerbayar, $khusus, $mentionManual, $tautanManual, $diminta, $maksItem, &$kataDicoba) {
                        if ($this->option('manual')) {
                            Cache::forget(self::KUNCI_MANUAL);
                        }
                        $hasil = ['baru' => 0, 'duplikat' => 0, 'isu' => 0, 'per_platform' => []];
                        if ($tautanManual && $diminta) {
                            $this->ambilTautan($ingest, $apify, $kendali, $hasil, $diminta, $tautanManual, $sekarang, $cakupan);

                            return $hasil;
                        }
                        $kataDulu = false;
                        if ($this->option('terjadwal') && $rutinBiasa) {
                            $kunciPrioritas = 'ews.ingest.rutin.prioritas_kata_dulu';
                            $kataDulu = (bool) Cache::get($kunciPrioritas, true);
                            Cache::forever($kunciPrioritas, ! $kataDulu);
                        }
                        $sumberKhusus = function () use ($ingest, $apify, $kendali, &$hasil, $instagram, $sekarang, $kataInstagram,
                            $lookback, $cakupan, $akunInstagram, $kataMention, $akunMention, $pencarian, $kataKapolri, $maksItem) {
                            if ($instagram) {
                                $this->gabungkan($hasil, $ingest->jalankan($sekarang, $kataInstagram, null, [Platform::Instagram], $lookback, cakupanKode: $cakupan, akunInstagram: $akunInstagram));
                            }
                            $this->cariMention($ingest, $hasil, $kataMention, $akunMention, $pencarian, $sekarang, $lookback, $cakupan);
                            $this->cariKapolri($ingest, $apify, $kendali, $hasil, $kataKapolri, $pencarian, $sekarang, $lookback, $cakupan, $maksItem);
                        };
                        if ($mentionManual) {
                            // Mention base: semua @handle satu platform digabung per run, tanpa pencarian kata kunci.
                            $this->cariMentionGabung($ingest, $apify, $kendali, $hasil, $kataMention, $akunMention, $pencarian, $sekarang, $lookback, $cakupan, $maksItem);

                            return $hasil;
                        }
                        // Bergantian prioritas kata utama vs. jalur khusus, agar satu jalur tidak selalu
                        // menghabiskan izin sebelum jalur lain. Kedua jalur tetap tunduk pada jatah yang sama.
                        if (! $kataDulu) {
                            $sumberKhusus();
                        }
                        // Berita dari RSS gratis diambil sekali untuk semua kata kunci dan tidak dihitung ke target
                        // "Postingan baru per jam": target itu mengendalikan kredit, jadi hanya menghitung media sosial.
                        $beritaBaru = 0;
                        if ($beritaRss) {
                            $kataBerita = $kataKapolri ? $daftarKata->concat([$kataKapolri]) : $daftarKata;
                            $berita = $this->simpan($ingest, $kataBerita, [Platform::MediaOnline],
                                $this->kumpulkan($apify, $kendali, $kataBerita, [Platform::MediaOnline], $sejakBerita, null, end($tahap), true, $sekarang, $khusus), $sekarang, $cakupan);
                            $this->gabungkan($hasil, $berita);
                            $beritaBaru = $berita['baru'];
                        }
                        if ($this->option('terjadwal') && $rutinBiasa) {
                            $this->ambilKataTerjadwal($ingest, $apify, $kendali, $hasil, $kataDicoba, $kataBerbayar, $pencarian,
                                $sekarang, $lookback, $cakupan, $tahap, $target, $perPutaran, $beritaBaru);
                            if ($kataDulu && ! $kendali->dijedaSampai() && ! app(AmbilCepat::class)->dipotongSejak($sekarang)
                                && $sekarang->diffInMinutes(now(), true) < self::BATAS_MENIT_SIKLUS) {
                                $sumberKhusus();
                            }

                            return $hasil;
                        }
                        $mulai = now();
                        foreach ($tahap as $perKata) {
                            foreach ($rutinBiasa ? $kataBerbayar->chunk($perPutaran) : [$kataBerbayar] as $kelompok) {
                                $kelompok = $kelompok->values();
                                $mulaiPutaran = now();
                                $kumpul = $this->kumpulkan($apify, $kendali, $kelompok, $pencarian, $sekarang->copy()->subHours($lookback), null, $perKata, false, $sekarang, $khusus);
                                $this->gabungkan($hasil, $this->simpan($ingest, $kelompok, $pencarian, $kumpul, $sekarang, $cakupan));
                                $dicoba = $kumpul['dicoba_kata'];
                                $kataDicoba = $kataDicoba->concat($kelompok->take($dicoba));
                                // Siklus per jam harus selesai sebelum siklus berikutnya: putaran berikutnya tidak dimulai bila
                                // diperkirakan selama putaran ini dan melewati batas. Anggaran yang memotong run juga menghentikan ulangan.
                                if (! $rutinBiasa || $hasil['baru'] - $beritaBaru >= $target || $dicoba < $kelompok->count()
                                    || $mulai->diffInMinutes(now(), true) + $mulaiPutaran->diffInMinutes(now(), true) >= self::BATAS_MENIT_SIKLUS) {
                                    break 2;
                                }
                            }
                        }

                        return $hasil;
                    };
                    // Scrap Now memakai jatah manual harian (ews.anggaran_manual), bukan jatah per jam pengambilan terjadwal.
                    // Sesi 5, 10, dan 15 menit ada di jalankanCepat(): jatah manual yang sama, tanpa jatah wilayah.
                    $diLuarJatah = $pemicu === 'manual';
                    ApifyBudget::jatahPerPlatform($jatahPlatform);
                    IngestKonten::$cocok = $khusus ? [] : null;
                    try {
                        $hasil = $diLuarJatah
                            ? app(\App\Services\Ingesti\ApifyBudget::class)->sebagaiManual(fn () => PengambilanLog::catat($pemicu, $siklus))
                            : ($pemicu === 'terjadwal' && $rutinBiasa
                                ? \App\Services\Ingesti\JatahWilayah::dalam(fn () => PengambilanLog::catat($pemicu, $siklus))
                                : PengambilanLog::catat($pemicu, $siklus));
                    } finally {
                        \App\Services\Ingesti\ApifyBudget::jatahPerPlatform(null);
                        if ($khusus) {
                            Cache::put(self::KUNCI_MANUAL_HASIL, ['kata_kunci_id' => $diminta->id, 'sumber_id' => array_values(array_unique(IngestKonten::$cocok))], now()->addHours(3));
                        }
                        IngestKonten::$cocok = null;
                    }

                    if ($pemicu === 'terjadwal') {
                        $this->beritahuSelesai($hasil, $kataDicoba->unique('id')->count());
                    }

                    if (array_sum(array_column($hasil['per_platform'], 'berhasil')) > 0) {
                        Cache::forever(self::KUNCI_HEARTBEAT, now()->toIso8601String());
                    }
                    // Giliran selalu maju ke kata setelah yang terakhir dicoba, juga bila semua kata siklus ini dicoba;
                    // platform atau kata kunci yang gagal tidak membekukannya.
                    if (! $lampau && ! $kataManual && $kataDicoba->isNotEmpty()) {
                        Cache::forever('ews.ingest.rutin.kata_terakhir', $kataDicoba->last()->getKey());
                    }
                    $this->info('Kata kunci: '.$kataDicoba->unique('id')->pluck('kata')->implode(', '));
                    // Naik kelas: hitung berita gratis per tema setelah pengambilan utama, supaya pembatasan Google tidak
                    // mengganggu berita 12 kata jam ini. Hasilnya dipakai pemilihan kata putaran berikutnya.
                    if ($kataTema !== null) {
                        try {
                            $naik = app(\App\Services\Ingesti\LonjakanTema::class)->ukur();
                            $this->info('Naik kelas: '.($naik ?? 'tidak ada'));
                        } catch (\Throwable $galat) {
                            report($galat);
                        }
                    }
                } else {
                    $hasil = PengambilanLog::catat('standar', fn () => $ingest->jalankan());
                    if (array_sum(array_column($hasil['per_platform'], 'berhasil')) > 0) {
                        Cache::forever(self::KUNCI_HEARTBEAT, now()->toIso8601String());
                    }
                }
            } finally {
                // Gagal sebelum siklus mulai: permintaan tetap habis. Permintaan baru yang masuk selama siklus berjalan (nilainya lain) dibiarkan.
                if (($permintaan ?? null) && Cache::get(self::KUNCI_MANUAL) === $permintaan) {
                    Cache::forget(self::KUNCI_MANUAL);
                }
                $lock->release();
            }
        }

        $this->info("Konten baru: {$hasil['baru']}, duplikat dilewati: {$hasil['duplikat']}, data diperbarui: {$hasil['isu']}.");
        $this->perbaruiKartuKredit();

        if ($this->option('rutin')) {
            foreach ($hasil['per_platform'] as $platform => $status) {
                $this->line("{$platform}: {$status['berhasil']} berhasil, {$status['gagal']} gagal, {$status['item']} diambil dari ".($status['mentah'] ?? 0)." mentah, ".($status['dibuang'] ?? 0).' dibuang (tak cocok kata kunci), '.($status['promo'] ?? 0).' promo judi, '.($status['bukan_warga'] ?? 0).' dari akun instansi, '.($status['dilewati'] ?? 0)." dilewati, {$status['dipertahankan']} lolos wilayah, ".($status['ai_gagal'] ?? 0).' ke kamus (Autonomus gagal).');
            }
            if (array_sum(array_column($hasil['per_platform'], 'berhasil')) === 0
                && (array_sum(array_column($hasil['per_platform'], 'gagal')) > 0
                    || array_sum(array_column($hasil['per_platform'], 'dilewati_kuota')) === 0)) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * Siklus terjadwal selesai: beri tahu Super Admin saja (sisi developer),
     * bukan pengguna Polda atau Mabes lain.
     *
     * @param  array{baru: int, isu: int, per_platform: array<string, array{berhasil: int, gagal: int}>}  $hasil
     */
    /**
     * Kartu Pemakaian kredit langsung berkurang setelah tiap siklus (terjadwal, Scrap Now, ambil cepat 5/10/15 menit).
     * Hasilnya diabaikan: snapshot yang gagal tidak menggagalkan siklus dan dicoba lagi di menit ke-10 tiap jam.
     * Tanpa kartu, snapshot per jam sudah cukup.
     */
    private function perbaruiKartuKredit(): void
    {
        if (config('ews.sumber.driver') !== 'apify' || ! config('ews.kuota_tampil')) {
            return;
        }
        try {
            $this->callSilently(SnapshotPemakaianApifyCommand::class);
        } catch (\Throwable $galat) {
            report($galat);
        }
    }

    private function beritahuSelesai(array $hasil, int $jumlahKata): void
    {
        $berhasil = array_sum(array_column($hasil['per_platform'], 'berhasil'));
        $gagal = array_sum(array_column($hasil['per_platform'], 'gagal'));
        $kuota = array_sum(array_column($hasil['per_platform'], 'dilewati_kuota'));
        $judul = $berhasil > 0 ? 'Pengambilan data selesai' : ($gagal === 0 && $kuota > 0 ? 'Pengambilan menunggu jatah kredit' : 'Pengambilan data gagal');
        $pesan = sprintf('Putaran %s WIB, %d kata kunci: %d konten baru, %d data diperbarui%s.',
            now()->setTimezone('Asia/Jakarta')->format('H.i'), $jumlahKata, $hasil['baru'], $hasil['isu'],
            ($gagal > 0 ? ", {$gagal} pengambilan platform gagal" : '').($kuota > 0 ? ", {$kuota} run dilewati karena jatah kredit" : ''));

        try {
            Pengguna::query()->where('aktif', true)->get()
                ->filter(fn (Pengguna $pengguna) => $pengguna->penerimaNotifikasiPengambilan())
                ->each(fn (Pengguna $pengguna) => $pengguna->notify(new PengambilanNotifikasi($judul, $pesan)));
        } catch (\Throwable $galat) {
            // Data sudah tersimpan; pemberitahuan yang gagal tidak boleh menggagalkan siklus.
            report($galat);
        }
    }

    /** @return array<int, Platform> */
    private function platformRutin(): array
    {
        $platforms = [];

        foreach (Platform::cases() as $platform) {
            if ($platform === Platform::FacebookGroup) {
                continue;
            }

            if (is_string(config("services.apify.aktor.{$platform->value}"))
                && config("services.apify.aktor.{$platform->value}") !== ''
                && is_array(config("services.apify.input.{$platform->value}"))) {
                $platforms[] = $platform;
            }
        }

        return $platforms;
    }

    /**
     * Ambil cepat: semua kata kunci aktif pada platform rutin, paling lama sampai batas sesi, memakai jatah manual
     * harian seperti Scrap Now. Hasil disimpan begitu tiap run selesai, ditandai asal 'cepat', tanpa notifikasi ke siapa pun.
     * Detak, giliran kata kunci, dan pemberitahuan siklus per jam tidak disentuh. Kunci siklus sudah dipegang sesi.
     */
    private function jalankanCepat(string $id, IngestKonten $ingest, ApifySumberKonten $apify, KendaliPengambilan $kendali): int
    {
        $cepat = app(AmbilCepat::class);
        $sesi = $cepat->sesi();
        if (($sesi['id'] ?? null) !== $id || $sesi['status'] !== 'berjalan') {
            return self::SUCCESS;
        }

        Isu::$tanpaNotifikasi = true;
        try {
            // Specific berbatas waktu: hanya frasa yang diketik (baris "khusus" sengaja nonaktif, jadi dicari langsung).
            $khusus = isset($sesi['kata_kunci_id']) ? KataKunci::query()->where('kelompok', 'khusus')->find($sesi['kata_kunci_id']) : null;
            $daftarKata = $khusus ? collect([$khusus]) : $this->kataRutin();
            $platforms = array_values(array_filter($this->platformRutin(), $kendali->aktif(...)));
            $cakupan = app(ParameterService::class)->wilayahPengambilan();
            if ($daftarKata->isEmpty() || $platforms === []
                || ($cakupan !== null && ! Satuan::query()->whereIn('kode', $cakupan)->exists())) {
                $cepat->akhiri($id, 'gagal', 'Tidak ada kata kunci, sumber, atau wilayah pengambilan yang aktif.');

                return self::FAILURE;
            }

            $batas = Carbon::parse($sesi['batas']);
            $berhenti = fn () => $cepat->dimintaBerhenti($id) || $kendali->dijedaSampai() !== null;
            $ditolak = null;
            $hasil = app(ApifyBudget::class)->sebagaiManual(fn () => PengambilanLog::catat('cepat', function () use ($ingest, $apify, $kendali, $daftarKata, $platforms, $cakupan, $batas, $berhenti, $khusus, &$ditolak) {
                $sekarang = now();
                if (config('ews.sumber.driver') !== 'apify') {
                    return $ingest->jalankan($sekarang, $khusus, platformPilihan: $platforms, cakupanKode: $cakupan, asal: 'cepat');
                }

                return $this->siklusCepat($ingest, $apify, $kendali, $daftarKata, $platforms, $cakupan, $sekarang, $batas, $berhenti, $ditolak, $khusus !== null);
            }));

            $gagalTotal = array_sum(array_column($hasil['per_platform'], 'berhasil')) === 0
                && array_sum(array_column($hasil['per_platform'], 'gagal')) > 0;
            // Hanya alasan penolakan kredit yang ditampilkan; galat penyedia bisa memuat istilah teknis dan tetap di log.
            $cepat->akhiri($id, $gagalTotal ? 'gagal' : 'selesai',
                $gagalTotal ? 'Semua sumber gagal diambil. Rinciannya ada di log pengambilan.' : $ditolak);
            $this->info("Ambil cepat: {$hasil['baru']} konten baru, {$hasil['duplikat']} duplikat dilewati.");
            $this->perbaruiKartuKredit();

            return self::SUCCESS;
        } catch (\Throwable $galat) {
            report($galat);
            $cepat->akhiri($id, 'gagal', 'Pengambilan terhenti karena galat. Data yang sudah masuk tetap tersimpan.');

            return self::FAILURE;
        } finally {
            Isu::$tanpaNotifikasi = false;
            $cepat->lepasKunci($sesi);
        }
    }

    private function siklusCepat(IngestKonten $ingest, ApifySumberKonten $apify, KendaliPengambilan $kendali, Collection $daftarKata, array $platforms, ?array $cakupan, CarbonInterface $sekarang, CarbonInterface $batas, callable $berhenti, ?string &$ditolak, bool $percayaPencarian = false): array
    {
        $hasil = ['baru' => 0, 'duplikat' => 0, 'isu' => 0, 'per_platform' => []];
        $kata = $daftarKata->pluck('kata', 'id')->all();
        $sejak = $sekarang->copy()->subHours((int) config('ews.sumber.rutin_lookback_jam', 36));
        $maksItem = max(1, (int) app(ParameterService::class)->nilai('apify_maks_item'));
        $terima = function (Platform $platform, array $items) use ($ingest, $daftarKata, $kata, $cakupan, $sekarang, $percayaPencarian, &$hasil) {
            $peta = [];
            $stat = ['berhasil' => 0, 'gagal' => 0, 'item' => 0, 'dipertahankan' => 0, 'dibuang' => 0, 'dilewati' => 0];
            // Specific: hasil pencarian frasa dipercaya walau teksnya tidak memuat tiap kata persis, sama seperti kumpulkan().
            $items = collect($items)->when($percayaPencarian, fn (Collection $c) => $c->map(fn (array $item) => $item + ['kata_pencarian' => reset($kata)]));
            $this->petakanKata($items->unique('tautan'), $platform->value, $kata, $peta, $stat, $kata);
            $this->gabungkan($hasil, $this->simpan($ingest, $daftarKata, [$platform], ['peta' => $peta, 'stat' => [$platform->value => $stat]], $sekarang, $cakupan, 'cepat'));
        };

        // Berita dari RSS gratis, seperti putaran rutin, diambil selagi gelombang pertama berjalan di layanan pengambilan data; paling lama
        // satu menit supaya tidak memakan jatah waktu platform lain.
        $berita = null;
        if (config('ews.sumber.berita_rss') && in_array(Platform::MediaOnline, $platforms, true)) {
            $platforms = array_values(array_filter($platforms, fn (Platform $p) => $p !== Platform::MediaOnline));
            $berita = function () use ($terima, $kata, $sekarang, $batas, $berhenti, &$hasil) {
                $cukup = now()->addSeconds(60)->min($batas);
                $r = app(GoogleNewsSumberKonten::class)->ambilSemua(array_values($kata), $sekarang->copy()->subHours(2),
                    fn () => $berhenti() || now()->greaterThanOrEqualTo($cukup));
                $terima(Platform::MediaOnline, collect($r['items'])->sortByDesc('diambil_pada')->groupBy('kata_pencarian')
                    ->flatMap(fn (Collection $grup) => $grup->take(max(1, (int) config('ews.sumber.berita_rss_per_kata'))))->all());
                $this->gabungkan($hasil, ['baru' => 0, 'duplikat' => 0, 'isu' => 0,
                    'per_platform' => [Platform::MediaOnline->value => ['berhasil' => $r['berhasil'], 'gagal' => $r['gagal']]]]);
            };
        }

        $stat = $apify->ambilBerbatas(array_values($kata), $platforms, $sejak, $maksItem, $batas, $berhenti, $terima, $berita);
        foreach ($stat as $nama => $s) {
            if ($s['kode'] !== null) {
                $kendali->nonaktifkanKarenaDitolak(Platform::from($nama), $s['kode']);
            }
            $ditolak ??= $s['ditolak'];
            $this->gabungkan($hasil, ['baru' => 0, 'duplikat' => 0, 'isu' => 0, 'per_platform' => [$nama => array_filter(
                ['berhasil' => $s['berhasil'], 'gagal' => $s['gagal'], 'dilewati' => $s['dilewati'], 'galat' => $s['galat'],
                    'dilewati_kuota' => $s['dilewati_kuota'] ?? 0, 'alasan_kuota' => $s['alasan_kuota'] ?? null],
                fn ($nilai) => $nilai !== null)]]);
        }

        return $hasil;
    }

    private function jalankanHistoris(IngestKonten $ingest, ApifySumberKonten $apify, KendaliPengambilan $kendali): int
    {
        if (config('ews.sumber.driver') !== 'apify') {
            $this->error('Pengambilan historis memerlukan driver pengambilan data.');

            return self::FAILURE;
        }

        $lock = Cache::lock('ews.ingest.siklus', 7500);
        if (! $lock->get()) {
            $this->info('Putaran pengambilan lain sedang berjalan; permintaan historis tetap menunggu.');

            return self::SUCCESS;
        }

        try {
            if ($kendali->dijedaSampai()) {
                $this->info('Pengambilan dijeda; permintaan historis tetap menunggu.');

                return self::SUCCESS;
            }

            $permintaan = Cache::get(self::KUNCI_HISTORIS);
            if (! is_array($permintaan)) {
                return self::SUCCESS;
            }

            $idKata = array_map('intval', (array) ($permintaan['kata_kunci_ids'] ?? [$permintaan['kata_kunci_id'] ?? 0]));
            $daftarKata = KataKunci::query()->where('aktif', true)->whereIn('id', $idKata)->orderBy('id')->get();
            $platforms = collect((array) ($permintaan['platforms'] ?? [$permintaan['platform'] ?? '']))
                ->map(fn ($nilai) => Platform::tryFrom((string) $nilai))
                ->filter(fn (?Platform $platform) => $platform && $apify->mendukungRentangHistoris($platform) && $kendali->aktif($platform))
                ->values()->all();
            $peminta = Pengguna::query()->find($permintaan['diminta_oleh'] ?? null);
            if ($daftarKata->isEmpty() || $platforms === [] || ! $peminta?->aktif || ! $peminta->punyaHak(Hak::PengambilanManual)) {
                Cache::forget(self::KUNCI_HISTORIS);
                $this->error('Permintaan historis dibatalkan karena kata kunci atau sumber sudah tidak aktif/tersedia.');

                return self::FAILURE;
            }

            try {
                $mulai = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($permintaan['mulai'] ?? ''), 'Asia/Jakarta');
                $sampai = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($permintaan['sampai'] ?? ''), 'Asia/Jakarta')->endOfDay();
                if (! $mulai || ! $sampai || $mulai->greaterThan($sampai) || $sampai->isFuture()) {
                    throw new \RuntimeException('Rentang tanggal tidak valid.');
                }
            } catch (\Throwable) {
                Cache::forget(self::KUNCI_HISTORIS);
                $this->error('Rentang tanggal historis tidak valid.');

                return self::FAILURE;
            }

            $cakupan = app(ParameterService::class)->wilayahPengambilan();
            if ($cakupan !== null && ! Satuan::query()->whereIn('kode', $cakupan)->exists()) {
                Cache::forget(self::KUNCI_HISTORIS);
                $this->error('Wilayah pengambilan '.implode(', ', $cakupan).' belum ada di Master Data; permintaan historis dihentikan.');

                return self::FAILURE;
            }

            Cache::forget(self::KUNCI_HISTORIS);

            try {
                $sekarang = now();
                $hasil = PengambilanLog::catat('historis', fn () => $this->simpan(
                    $ingest, $daftarKata, $platforms,
                    $this->kumpulkan($apify, $kendali, $daftarKata, $platforms, $mulai, $sampai, (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('apify_maks_item')),
                    $sekarang, $cakupan,
                ));
            } catch (\Throwable $galat) {
                $this->error('Pengambilan historis gagal: '.$galat->getMessage());

                return self::FAILURE;
            }

            $this->info("Pengambilan historis selesai untuk {$daftarKata->count()} kata kunci di ".count($platforms)." sumber: {$hasil['baru']} konten baru, {$hasil['duplikat']} duplikat dilewati.");

            return array_sum(array_column($hasil['per_platform'], 'berhasil')) > 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    /**
     * Setiap platform punya antrean kata sendiri. Platform yang jatahnya habis tidak memotong
     * antrean platform lain. Tahap kedua tidak mengulang pencarian Instagram bertarif halaman.
     * Tidak mengubah plafon, alokasi, interval maupun izin kredit.
     */
    private function ambilKataTerjadwal(IngestKonten $ingest, ApifySumberKonten $apify, KendaliPengambilan $kendali,
        array &$hasil, Collection &$kataDicoba, Collection $kata, array $platforms, CarbonInterface $sekarang,
        int $lookback, ?array $cakupan, array $tahap, int $target, int $perPutaran, int $beritaBaru): void
    {
        $mulai = $sekarang;
        $sejak = $sekarang->copy()->subHours($lookback);
        $antrean = [];
        $durasiTerakhir = [];
        $habis = [];
        foreach ($platforms as $platform) {
            $antrean[$platform->value] = \App\Services\Ingesti\GiliranPlatform::urutanPlatform($kata, $platform)->chunk($perPutaran)->values();
        }
        foreach ($tahap as $nomor => $perKata) {
            $jumlah = max([1, ...array_map(fn (Collection $a) => $a->count(), array_values($antrean))]);
            for ($i = 0; $i < $jumlah; $i++) {
                // Target checked per round, so the first platform cannot always starve the rest.
                if ($hasil['baru'] - $beritaBaru >= $target) {
                    return;
                }
                foreach ($platforms as $platform) {
                    $nama = $platform->value;
                    if (isset($habis[$nama]) || ! isset($antrean[$nama][$i])) {
                        continue;
                    }
                    if ($nomor > 0 && $platform === Platform::Instagram
                        && str_replace('/', '~', (string) config('services.apify.aktor.instagram')) === 'data_direct~instagram-posts-scraper') {
                        continue;
                    }
                    if ($mulai->diffInMinutes(now(), true) >= self::BATAS_MENIT_SIKLUS
                        || $kendali->dijedaSampai() || app(AmbilCepat::class)->dipotongSejak($sekarang)) {
                        return;
                    }
                    if ($mulai->diffInMinutes(now(), true) + ($durasiTerakhir[$nama] ?? 0) >= self::BATAS_MENIT_SIKLUS) {
                        $habis[$nama] = true;

                        continue;
                    }
                    $mulaiKelompok = now();
                    $kelompok = $antrean[$nama][$i]->values();
                    $kumpul = $this->kumpulkan($apify, $kendali, $kelompok, [$platform], $sejak, null,
                        $perKata, false, $sekarang, false, $kata);
                    $dicoba = $kumpul['dicoba_kata'];
                    \App\Services\Ingesti\GiliranPlatform::catatPercobaan($platform, $kelompok, $dicoba, $sekarang);
                    $kataDicoba = $kataDicoba->concat($kelompok->take($dicoba));
                    $this->gabungkan($hasil, $this->simpan($ingest, $kata, [$platform], $kumpul, $sekarang, $cakupan));
                    $durasiTerakhir[$nama] = $mulaiKelompok->diffInMinutes(now(), true);
                    if ($dicoba < $kelompok->count()) {
                        $habis[$nama] = true;
                    }
                }
            }
        }
    }

    /** Kata kunci aktif menurut giliran (mulai setelah yang terakhir diproses), paling banyak $jumlah bila diisi. */
    private function kataRutin(?int $jumlah = null): Collection
    {
        $aktif = KataKunci::query()->where('aktif', true)->orderBy('id')->get();
        $terakhir = (int) Cache::get('ews.ingest.rutin.kata_terakhir', 0);
        $urut = $aktif->where('id', '>', $terakhir)->concat($aktif->where('id', '<=', $terakhir));

        return ($jumlah ? $urut->take($jumlah) : $urut)->values();
    }

    /**
     * Ambil semua kata kunci dari tiap platform (satu run berdaftar atau satu run per kata kunci, lihat
     * ApifySumberKonten::ambilSemua), lalu petakan tiap item ke kata kunci yang dimuat teksnya. Item yang tidak
     * memuat kata kunci aktif apa pun dibuang dan dihitung.
     *
     * @return array{peta: array<int, array<string, array>>, stat: array<string, array>, dicoba_kata: int}
     */
    private function kumpulkan(ApifySumberKonten $apify, KendaliPengambilan $kendali, Collection $daftarKata, array $platforms, CarbonInterface $sejak, ?CarbonInterface $akhir, ?int $perKata, bool $beritaRss = false, ?CarbonInterface $siklusMulai = null, bool $percayaPencarian = false, ?Collection $kataPemetaan = null): array
    {
        $kata = $daftarKata->pluck('kata', 'id')->all();
        // Pemetaan memakai kata beserta variannya; jatuh ke kata pencarian hanya untuk kata tanpa varian (perilaku lama).
        $kataPeta = ($kataPemetaan ?? $daftarKata)->mapWithKeys(fn (KataKunci $k) => [$k->id => $k->istilahPeta()])->all();
        $kataCadangan = ($kataPemetaan ?? $daftarKata)->pluck('kata', 'id')->all();
        $kataCadanganRss = ($kataPemetaan ?? $daftarKata)->filter(fn (KataKunci $k) => empty($k->varian))->pluck('kata', 'id')->all();
        $peta = [];
        $stat = [];
        $dicobaKata = 0;
        $terpotong = [];

        foreach ($platforms as $urutan => $platform) {
            // shortcut: tanda hidup ditulis per platform, per gelombang pengambilan data (ApifySumberKonten), per kata kunci yang disimpan, dan per akun mention;
            // satu langkah lain yang diam lebih dari PenarikanSegera::BATAS_MENIT membuat siklus tampak mati. Tambah panggilan di langkah itu bila terjadi.
            PenarikanSegera::denyut();
            if ($urutan > 0 && $kendali->dijedaSampai()) {
                break;
            }
            // Perintah ambil data baru memotong siklus ini; yang sudah terkumpul tetap disimpan pemanggil.
            if ($siklusMulai && app(AmbilCepat::class)->dipotongSejak($siklusMulai)) {
                break;
            }
            $nama = $platform->value;
            $stat[$nama] = ['berhasil' => 0, 'gagal' => 0, 'item' => 0, 'dipertahankan' => 0, 'dibuang' => 0, 'dilewati' => 0];
            if (! $kendali->aktif($platform)) {
                $stat[$nama]['nonaktif'] = true;

                continue;
            }

            // Media online dan YouTube dibatasi; selisihnya dialihkan ke X, Instagram, Facebook, dan Threads.
            $jatah = \App\Services\Ingesti\JatahPlatform::untuk($nama, $perKata);
            $rss = $beritaRss && $platform === Platform::MediaOnline;
            // Berita gratis: kata dan variannya digabung OR dalam satu kueri per kata kunci.
            $r = $rss ? app(GoogleNewsSumberKonten::class)->ambilSemua($daftarKata->map(fn (KataKunci $k) => $k->kueriBerita())->values()->all(), $sejak) : null;
            // RSS ditolak atau tidak terjangkau untuk semua kata kunci: pakai aktor berbayar dengan jatah kecilnya.
            if ($r === null || $r['berhasil'] === 0) {
                $rss = false;
                // Satu kueri per kata kunci (biaya tetap): OR bila platformnya menerima, selain itu istilah utama bergiliran per jam.
                $r = $apify->ambilSemua($daftarKata->map(fn (KataKunci $k) => $k->kueriMedsos($nama, intdiv(now()->getTimestamp(), 3600)))->values()->all(), $platform, $sejak, $jatah, $akhir);
            }
            if ($r['kode'] !== null) {
                $kendali->nonaktifkanKarenaDitolak($platform, $r['kode']);
            }
            $dicobaKata = max($dicobaKata, $r['kata_dicoba'] ?? 0);
            if (($r['dilewati'] ?? 0) > 0 && ($r['kata_dicoba'] ?? 0) > 0) {
                $terpotong[] = $r['kata_dicoba'];
            }
            // Run yang tidak mendapat izin bukan kegagalan Actor.
            $stat[$nama] = ['berhasil' => $r['berhasil'], 'gagal' => $r['gagal'], 'dilewati' => $r['dilewati'], 'mentah' => $r['mentah'],
                'dilewati_kuota' => $r['dilewati_kuota'] ?? 0, 'lolos_sumber' => $r['lolos_sumber'] ?? count($r['items'])] + $stat[$nama];
            if (isset($r['alasan_kuota'])) {
                $stat[$nama]['alasan_kuota'] = $r['alasan_kuota'];
            }
            if ($r['galat'] !== null) {
                $stat[$nama]['galat'] = $r['galat'];
            }

            $items = collect($r['items'])->unique('tautan');
            if ($rss) {
                // Berita terbaru per kata pencarian; RSS memberi sampai 100 per kata kunci.
                $items = $items->sortByDesc('diambil_pada')->groupBy('kata_pencarian')
                    ->flatMap(fn (Collection $grup) => $grup->take(max(1, (int) config('ews.sumber.berita_rss_per_kata'))));
            }
            // Specific: frasanya diketik pengguna, jadi hasil pencarian sumber dipercaya walau teksnya tidak memuat tiap kata
            // persis ("ditembak" untuk "tembak"); petakanKata() menerimanya lewat kata_pencarian, seperti berita RSS.
            if ($percayaPencarian) {
                $items = $items->map(fn (array $item) => $item + ['kata_pencarian' => array_values($kata)[0]]);
            }
            $this->petakanKata($items, $nama, $kataPeta, $peta, $stat[$nama], $rss && ! $percayaPencarian ? $kataCadanganRss : $kataCadangan);
        }

        // Platform yang terpotong anggaran menentukan giliran, supaya kata kunci sisanya tidak terus terlewat.
        return ['peta' => $peta, 'stat' => $stat, 'dicoba_kata' => $terpotong === [] ? $dicobaKata : min($terpotong)];
    }

    /** Petakan tiap item satu platform ke kata kunci yang dimuat teksnya, sambil mencatat yang dibuang. */
    private function petakanKata(Collection $items, string $nama, array $kata, array &$peta, array &$stat, array $cadangan = []): void
    {
        $pemeta = app(PemetaKataKunci::class);
        $stat['item'] = $items->count();
        foreach ($items as $item) {
            // Yang dipantau suara warga: postingan yang diunggah akun resmi Polda/Polres dilewati.
            if (config('ews.sumber.lewati_akun_instansi') && ($item['penulis_instansi'] ?? false)) {
                $stat['bukan_warga'] = ($stat['bukan_warga'] ?? 0) + 1;

                continue;
            }
            // Berita RSS yang judulnya tidak memuat kata kunci tetap masuk ke kata pencariannya.
            $cocok = $pemeta->cocok($item, $kata) ?: array_keys($cadangan, $item['kata_pencarian'] ?? null, true);
            if ($cocok === []) {
                $stat['dibuang']++;

                continue;
            }
            foreach ($cocok as $id) {
                $peta[$id][$nama][] = $item;
            }
        }
    }

    /**
     * Simpan item per kata kunci lewat IngestKonten (mode dataset; saringan wilayah tetap di sana). Item yang cocok
     * beberapa kata kunci disimpan sekali: yang pertama membuat isu, yang berikutnya dihitung duplikat dan menghitung ulang isu itu.
     */
    private function simpan(IngestKonten $ingest, Collection $daftarKata, array $platforms, array $kumpul, CarbonInterface $sekarang, ?array $cakupan, ?string $asal = null): array
    {
        $total = ['baru' => 0, 'duplikat' => 0, 'isu' => 0, 'per_platform' => []];
        foreach ($daftarKata as $kata) {
            if (($kumpul['peta'][$kata->id] ?? []) === []) {
                continue;
            }
            PenarikanSegera::denyut();
            $this->gabungkan($total, $ingest->jalankan($sekarang, $kata, $kumpul['peta'][$kata->id], $platforms, null, null, $cakupan, asal: $asal));
        }

        // Berhasil/gagal/item dihitung per pengambilan platform, bukan dijumlahkan per kata kunci.
        foreach ($kumpul['stat'] as $platform => $stat) {
            $stat['dipertahankan'] = $total['per_platform'][$platform]['dipertahankan'] ?? 0;
            $stat['ai_gagal'] = $total['per_platform'][$platform]['ai_gagal'] ?? 0;
            $stat['promo'] = $total['per_platform'][$platform]['promo'] ?? 0;
            $total['per_platform'][$platform] = $stat;
        }

        return $total;
    }

    /**
     * Ambil dari tautan: satu run pembaca tautan per platform, lalu disimpan lewat jalur yang sama dengan Specific (penilaian
     * Autonomus, wilayah, alert). Tidak ada saringan kata kunci: operator sendiri yang memilih postingannya. Postingan paling lama
     * 30 hari (ApifySumberKonten::petakanTautan); yang sudah tersimpan dihitung duplikat dan tetap tampil di hasil.
     *
     * @param  array<string, list<string>>  $tautan  [kode platform => [url]]
     */
    private function ambilTautan(IngestKonten $ingest, ApifySumberKonten $apify, KendaliPengambilan $kendali, array &$hasil, KataKunci $kata, array $tautan, CarbonInterface $sekarang, ?array $cakupan): void
    {
        foreach ($tautan as $kode => $daftar) {
            $platform = Platform::tryFrom((string) $kode);
            if ($platform === null || ! is_array($daftar) || $daftar === []) {
                continue;
            }
            $stat = ['berhasil' => 0, 'gagal' => 0, 'item' => 0, 'dipertahankan' => 0, 'dibuang' => 0, 'dilewati' => 0];
            $item = $kendali->aktif($platform)
                ? $apify->bukaTautanBanyak($platform, [array_values($daftar)])[0]
                : new \RuntimeException(Platform::label($platform->value).' sedang dinonaktifkan di Master data.');
            if ($item instanceof \Throwable) {
                $hasil['per_platform'][$platform->value] = ['gagal' => 1, 'galat' => \Illuminate\Support\Str::limit($item->getMessage(), 200)] + $stat;

                continue;
            }
            PenarikanSegera::denyut();
            $stat['berhasil'] = 1;
            $stat['item'] = count($item);
            $this->gabungkan($hasil, $this->simpan($ingest, collect([$kata]), [$platform], ['peta' => [$kata->id => [$platform->value => $item]], 'stat' => [$platform->value => $stat]], $sekarang, $cakupan));
            // Tanpa ini kotak hasil hanya menampilkan 0 postingan tanpa alasan (galat platform tampil sebagai pesan, AmbilCepatController::jawab).
            $disimpan = (int) ($hasil['per_platform'][$platform->value]['dipertahankan'] ?? 0);
            $kurang = array_filter([
                $stat['item'] < count($daftar) ? (count($daftar) - $stat['item']).' tautan tidak terbaca (dihapus, privat, atau lebih dari 30 hari)' : null,
                $stat['item'] > $disimpan ? ($stat['item'] - $disimpan).' postingan tidak disimpan (bukan bahasa Indonesia, promo judi, atau di luar wilayah pengambilan)' : null,
            ]);
            if ($kurang !== []) {
                $hasil['per_platform'][$platform->value]['galat'] = Platform::label($platform->value).': '.implode('; ', $kurang).'.';
            }
        }
    }

    /**
     * Cari postingan yang menyebut tiap akun resmi terpilih, per platform yang aktif. Satu platform yang gagal (atau
     * kehabisan jatah) tidak menghentikan yang lain, dan tidak dicoba lagi untuk akun berikutnya di siklus ini.
     *
     * @param  list<array{0: string, 1: string}>  $akunMention
     * @param  array<int, Platform>  $platforms
     */
    private function cariMention(IngestKonten $ingest, array &$hasil, ?KataKunci $kata, array $akunMention, array $platforms, CarbonInterface $sekarang, int $lookback, ?array $cakupan): void
    {
        $gagal = [];
        foreach ($akunMention as [$nama, $handle]) {
            $platform = collect($platforms)->first(fn (Platform $p) => $p->value === $nama);
            if (! $kata || ! $platform || ($gagal[$nama] ?? false)) {
                continue;
            }
            PenarikanSegera::denyut();
            $satu = $ingest->jalankan($sekarang, $kata, null, [$platform], $lookback, '@'.$handle, $cakupan);
            $gagal[$nama] = ($satu['per_platform'][$nama]['gagal'] ?? 0) + ($satu['per_platform'][$nama]['dilewati_kuota'] ?? 0) > 0;
            $this->gabungkan($hasil, $satu);
        }
    }

    /**
     * Cari postingan yang menyebut Kapolri (kata ews.mention.kapolri_cari) di tiap platform aktif, semua kata sekali jalan per platform
     * (ApifySumberKonten::ambilSemua), lalu simpan lewat kata kunci sistem Kapolri. Seperti kata kunci biasa (petakanKata), hanya item yang
     * teksnya menyebut Kapolri (NotifikasiService::menyebutKapolri) yang disimpan, dan unggahan akun instansi dilewati.
     *
     * @param  array<int, Platform>  $platforms
     */
    private function cariKapolri(IngestKonten $ingest, ApifySumberKonten $apify, KendaliPengambilan $kendali, array &$hasil, ?KataKunci $kata, array $platforms, CarbonInterface $sekarang, int $lookback, ?array $cakupan, int $maksItem): void
    {
        $cari = array_values(array_filter(array_map('trim', explode(',', (string) config('ews.mention.kapolri_cari')))));
        if (! $kata || $cari === []) {
            return;
        }
        foreach ($platforms as $i => $platform) {
            if (! $kendali->aktif($platform) || ($i > 0 && $kendali->dijedaSampai())) {
                continue;
            }
            PenarikanSegera::denyut();
            $r = $apify->ambilSemua($cari, $platform, $sekarang->copy()->subHours($lookback), $maksItem);
            if ($r['kode'] !== null) {
                $kendali->nonaktifkanKarenaDitolak($platform, $r['kode']);
            }
            $nama = $platform->value;
            $items = collect($r['items'])->unique('tautan')
                ->reject(fn (array $item) => config('ews.sumber.lewati_akun_instansi') && ($item['penulis_instansi'] ?? false))
                ->filter(fn (array $item) => \App\Services\Notifikasi\NotifikasiService::menyebutKapolri(($item['judul'] ?? '').' '.$item['teks']))
                ->values();
            $satu = $ingest->jalankan($sekarang, $kata, [$nama => $items->all()], [$platform], $lookback, null, $cakupan);
            $satu['per_platform'][$nama] = ['berhasil' => $r['berhasil'], 'gagal' => $r['gagal'], 'dilewati' => $r['dilewati'], 'mentah' => $r['mentah'],
                'dilewati_kuota' => $r['dilewati_kuota'] ?? 0]
                + (isset($r['alasan_kuota']) ? ['alasan_kuota' => $r['alasan_kuota']] : [])
                + ($r['galat'] !== null ? ['galat' => $r['galat']] : []) + ($satu['per_platform'][$nama] ?? []);
            $this->gabungkan($hasil, $satu);
        }
    }

    /**
     * Mention base manual: per platform aktif, semua @handle akun resmi platform itu diambil sekali jalan (ApifySumberKonten::ambilSemua
     * menggabungnya), lalu disimpan dengan kata pencarian '@' supaya saringan akun instansi dan penanda penting IngestKonten berlaku.
     *
     * @param  list<array{0: string, 1: string}>  $akunMention
     * @param  array<int, Platform>  $platforms
     */
    private function cariMentionGabung(IngestKonten $ingest, ApifySumberKonten $apify, KendaliPengambilan $kendali, array &$hasil, ?KataKunci $kata, array $akunMention, array $platforms, CarbonInterface $sekarang, int $lookback, ?array $cakupan, int $maksItem): void
    {
        $diproses = 0;
        foreach ($platforms as $platform) {
            $handles = array_values(array_unique(array_map(fn (array $a) => '@'.$a[1], array_filter($akunMention, fn (array $a) => $a[0] === $platform->value))));
            if (! $kata || $handles === [] || ! $kendali->aktif($platform)) {
                continue;
            }
            PenarikanSegera::denyut();
            if ($diproses++ > 0 && $kendali->dijedaSampai()) {
                break;
            }
            $r = $apify->ambilSemua($handles, $platform, $sekarang->copy()->subHours($lookback), $maksItem);
            if ($r['kode'] !== null) {
                $kendali->nonaktifkanKarenaDitolak($platform, $r['kode']);
            }
            $nama = $platform->value;
            $items = collect($r['items'])->unique('tautan')->values();
            // Facebook dan Instagram mencari satu akun per run, dan tag di sana tampil sebagai nama, bukan @handle: hasilnya ditautkan
            // ke akun yang dicari. Platform berdaftar kata (X, TikTok, YouTube) menggabung banyak akun per run, jadi tetap perlu @handle di teks.
            if (! $apify->mendukungBatch($platform)) {
                $items = $items->map(fn (array $item) => empty($item['akun_resmi_satuan']) && isset($item['dicari'])
                    ? ['akun_resmi_satuan' => $apify->satuanUntukHandle($item['dicari'])] + $item : $item);
            }
            $satu = $ingest->jalankan($sekarang, $kata, [$nama => $items->all()], [$platform], $lookback, '@', $cakupan);
            // Berhasil/gagal/galat menurut run pengambilan data (bukan pembacaan dataset), seperti kumpulkan().
            $satu['per_platform'][$nama] = ['berhasil' => $r['berhasil'], 'gagal' => $r['gagal'], 'dilewati' => $r['dilewati'], 'mentah' => $r['mentah'],
                'dilewati_kuota' => $r['dilewati_kuota'] ?? 0]
                + (isset($r['alasan_kuota']) ? ['alasan_kuota' => $r['alasan_kuota']] : [])
                + ($r['galat'] !== null ? ['galat' => $r['galat']] : []) + ($satu['per_platform'][$nama] ?? []);
            $this->gabungkan($hasil, $satu);
        }
    }

    /** Jumlahkan hasil satu kata kunci ke hasil seluruh permintaan. */
    private function gabungkan(array &$total, array $satu): void
    {
        foreach (['baru', 'duplikat', 'isu'] as $kunci) {
            $total[$kunci] += $satu[$kunci];
        }
        foreach ($satu['per_platform'] as $platform => $status) {
            foreach ($status as $kunci => $nilai) {
                $total['per_platform'][$platform][$kunci] = is_int($nilai)
                    ? ($total['per_platform'][$platform][$kunci] ?? 0) + $nilai
                    : $nilai;
            }
        }
    }
}
