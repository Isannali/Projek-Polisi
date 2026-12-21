<?php

namespace App\Services\Ews;

use App\Enums\LevelIsu;
use App\Models\Isu;
use Illuminate\Support\Collection;

/**
 * Level satu alert dari skor Potensi Viral (porsi negatif narasi postingan, komentar, tayangan, dan share).
 * Lonjakan tetap dicatat sebagai penanda. Dipakai saat pengambilan konten dan saat ambang diubah.
 */
class LevelOtomatis
{
    public function __construct(private readonly SkorEws $skor) {}

    /** Jumlah postingan teratas (menurut engagement) yang dicek terhadap kata berisiko. */
    private const POSTINGAN_DICEK = 5;

    /** @param  Collection<int, \App\Models\SumberKonten>  $sumber */
    public function tentukan(Collection $sumber): LevelIsu
    {
        return $this->analisis($sumber)['level'];
    }

    /**
     * Level beserta alasan dan skor Potensi Viral, dalam kalimat yang sama untuk semua halaman.
     * Skor = 50% kekuatan narasi negatif + 30% komentar negatif + 15% interaksi + 5% tayangan di postingan negatif (lihat SkorEws)
     * (keputusan 2 Desember 2026). Keputusan 8 Desember 2026: level data negatif tidak lagi dari batas skor, syarat
     * komentar, kata berisiko, atau jangkauan, melainkan dari peringkat skor nasional (terapkanPeringkat). Level yang
     * dikembalikan di sini hanya perkiraan dari batas peringkat terakhir; positif/netral selalu Rendah (tanpa level).
     *
     * @param  Collection<int, \App\Models\SumberKonten>  $sumber
     * `singkat` = satu sebab penentu level dalam bahasa awam, untuk kartu; `alasan` = rincian lengkapnya.
     *
     * @return array{level: LevelIsu, alasan: string, singkat: string, skor: float, faktor: array<string, ?float>}
     */
    public function analisis(Collection $sumber): array
    {
        return $this->dariBahan($this->bahan($sumber));
    }

    /**
     * Bagian analisis() yang tidak bergantung pada bobot: porsi negatif tiap indikator, komentar, dan bukti jangkauan
     * serta beratnya isi. Disimpan sekali per alert supaya pratinjau dan analisis bobot cukup menjalankan dariBahan()
     * untuk tiap bobot yang dicoba, tanpa memuat ulang postingan (lihat BahanBobot).
     *
     * @param  Collection<int, \App\Models\SumberKonten>  $sumber
     * @return array{mentah: array<string, ?float>, jumlah_komentar: int, komentar_dari: string, bukti: array<string, mixed>}
     */
    public function bahan(Collection $sumber): array
    {
        $porsi = $this->skor->porsiNegatif($sumber, (bool) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('komentar_aktif'));
        $bukti = $this->bukti($sumber);
        // dariBahan() hanya memakai tiga kata pertama.
        $bukti['kata'] = array_slice($bukti['kata'], 0, 3);

        return ['mentah' => $porsi['mentah'], 'jumlah_komentar' => $porsi['jumlah_komentar'], 'komentar_dari' => $porsi['komentar_dari'], 'bukti' => $bukti,
            'negatif' => $sumber->contains(fn ($s) => $s->sentimen === 'negatif'),
            'belum' => ! $sumber->contains(fn ($s) => $s->sentimen === 'negatif') && $sumber->contains(fn ($s) => $s->sentimen === null)];
    }

    /**
     * Level, alasan, dan skor dari bahan() dengan bobot dan parameter yang berlaku sekarang.
     *
     * @param  array{mentah: array<string, ?float>, jumlah_komentar: int, komentar_dari: string, bukti: array<string, mixed>}  $bahan
     * @return array{level: LevelIsu, alasan: string, singkat: string, langkah: list<string>, skor: float, faktor: array<string, ?float>, negatif: bool}
     */
    public function dariBahan(array $bahan): array
    {
        $hasil = ['skor' => SkorEws::skorDari($bahan['mentah']), 'faktor' => array_map(fn (?float $c) => $c === null ? null : round($c, 4), $bahan['mentah']),
            'jumlah_komentar' => $bahan['jumlah_komentar'], 'komentar_dari' => $bahan['komentar_dari']];
        $skor = $hasil['skor'];
        // Aturan klien 7 Des 2026: tanpa postingan negatif (positif/netral) = cukup diketahui, tanpa level. Bahan lama tanpa kunci dianggap negatif.
        if (! ($bahan['negatif'] ?? true)) {
            $belum = (bool) ($bahan['belum'] ?? false);
            $teks = $belum ? 'Belum dinilai Autonomus: belum ada sentimen, tanpa level.' : 'Sentimen positif atau netral: cukup diketahui, tanpa level.';

            return ['level' => LevelIsu::Rendah, 'alasan' => $teks, 'singkat' => $belum ? 'Belum dinilai' : 'Cukup diketahui', 'langkah' => [$teks], 'skor' => $skor, 'faktor' => $hasil['faktor'], 'negatif' => false];
        }
        $persen = fn (?float $c) => $c === null ? 'tanpa data' : number_format($c * 100, 0, ',', '.').'%';

        // Keputusan 8 Desember 2026: level data negatif = peringkat skor di antara semua data negatif nasional, bukan lagi
        // batas skor dan syarat jangkauan. Level di sini hanya perkiraan dari batas peringkat terakhir (untuk penjelasan);
        // level yang berlaku adalah yang disimpan terapkanPeringkat(), jadi penulis level memakai kunci `negatif`.
        $level = self::perkiraan($skor, self::peringkatTerakhir()['batas'] ?? []);
        // Komentar belum dibaca satu per satu: angkanya porsi komentar yang jatuh di postingan bersentimen negatif.
        $labelKomentar = $hasil['komentar_dari'] === 'postingan' ? 'komentar di postingan negatif ' : 'komentar negatif ';
        $alasan = 'skor Potensi Viral '.number_format($skor, 0, ',', '.').'% (narasi negatif '.$persen($hasil['faktor']['narasi']).', '.$labelKomentar.$persen($hasil['faktor']['komentar'])
            .', tayangan '.$persen($hasil['faktor']['tayangan']).', interaksi '.$persen($hasil['faktor']['share']).')';

        return ['level' => $level, 'alasan' => $alasan, 'singkat' => 'Skor negatif '.number_format($skor, 0, ',', '.').'%',
            'langkah' => ['Skor Potensi Viral '.number_format($skor, 0, ',', '.').'%. '.self::keteranganPeringkat()], 'skor' => $skor, 'faktor' => $hasil['faktor'], 'negatif' => true];
    }

    /**
     * Keputusan pengguna 8 Desember 2026: persen data negatif nasional per level, dihitung dari skor tertinggi.
     * 5% teratas Kritis, 15% berikutnya Tinggi, 30% terbawah Rendah; sisanya (50%) Sedang.
     */
    public const JATAH = ['kritis' => 5, 'tinggi' => 15, 'rendah' => 30];

    private const KUNCI_PERINGKAT = 'ews:peringkat-level';

    /**
     * Jumlah data per level untuk $n data negatif. Kritis dan Tinggi dibulatkan ke bawah supaya tidak pernah melebihi
     * jatahnya; Rendah minimal 1 begitu ada 2 data, supaya tidak kosong.
     *
     * @return array{kritis: int, tinggi: int, sedang: int, rendah: int}
     */
    public static function bagiJatah(int $n): array
    {
        $kritis = intdiv($n * self::JATAH['kritis'], 100);
        $tinggi = intdiv($n * (self::JATAH['kritis'] + self::JATAH['tinggi']), 100) - $kritis;
        $rendah = $n >= 2 ? max(1, (int) round($n * self::JATAH['rendah'] / 100)) : 0;

        return ['kritis' => $kritis, 'tinggi' => $tinggi, 'sedang' => $n - $kritis - $tinggi - $rendah, 'rendah' => $rendah];
    }

    /**
     * Level tiap data negatif dari peringkat skornya. Skor kembar diurutkan menurut interaksi (9 Des 2026: sebelumnya
     * diundi, sehingga postingan dengan 135 ribu interaksi bisa di bawah berita tanpa pembaca); yang masih kembar
     * urutannya acak-tetap per id, bukan menurut waktu. Dengan "terbaru di atas" semua data kembar hari ini masuk satu
     * level, sehingga Rendah di Ringkasan harian tetap kosong; dengan urutan ini tiap hari dan tiap Polda kebagian tiap level.
     *
     * @param  array<int, float>  $skor  id => skor
     * @param  array<int, int>  $interaksi  id => jumlah interaksi, pemecah skor kembar
     * @return array<int, string> id => level, urut dari peringkat teratas
     */
    public static function peringkatDari(array $skor, array $interaksi = []): array
    {
        $kunci = fn (int $id) => [-$skor[$id], -($interaksi[$id] ?? 0), crc32((string) $id), $id];
        uksort($skor, fn (int $a, int $b) => $kunci($a) <=> $kunci($b));
        $id = array_keys($skor);
        $hasil = [];
        $mulai = 0;
        foreach (self::bagiJatah(count($id)) as $level => $jumlah) {
            $hasil += array_fill_keys(array_slice($id, $mulai, $jumlah), $level);
            $mulai += $jumlah;
        }

        return $hasil;
    }

    /**
     * Peringkat terakhir yang diterapkan: jumlah data negatif dan skor terkecil tiap level, untuk penjelasan dan grafik.
     *
     * @return array{jumlah: int, batas: array<string, float>, pada: string}|null
     */
    public static function peringkatTerakhir(): ?array
    {
        // Dibaca per baris daftar dan cache produksi adalah tabel database: diingat selama satu permintaan.
        return \Illuminate\Support\Facades\Cache::memo()->get(self::KUNCI_PERINGKAT);
    }

    /** Kalimat cara level ditetapkan, sama di semua halaman. */
    public static function keteranganPeringkat(): string
    {
        $sedang = 100 - array_sum(self::JATAH);
        $teks = 'Level ditetapkan dari peringkat skor di antara semua data negatif nasional: '.self::JATAH['kritis'].'% teratas Kritis, '.self::JATAH['tinggi']
            .'% berikutnya Tinggi, '.$sedang.'% Sedang, '.self::JATAH['rendah'].'% terbawah Rendah.';
        $terakhir = self::peringkatTerakhir();
        $mulai = collect($terakhir['batas'] ?? [])->only(['kritis', 'tinggi', 'sedang'])
            ->map(fn (float $batas, string $level) => LevelIsu::from($level)->label().' mulai skor '.number_format($batas, 0, ',', '.'))->implode(', ');

        return $mulai === '' ? $teks : $teks.' Pada peringkat terakhir ('.number_format($terakhir['jumlah'], 0, ',', '.').' data negatif): '.$mulai.'.';
    }

    /** @param  array<string, float>  $batas  skor terkecil tiap level pada peringkat terakhir */
    private static function perkiraan(float $skor, array $batas): LevelIsu
    {
        foreach (['kritis', 'tinggi', 'sedang'] as $level) {
            if (isset($batas[$level]) && $skor >= $batas[$level]) {
                return LevelIsu::from($level);
            }
        }

        return $batas === [] ? LevelIsu::Sedang : LevelIsu::Rendah;
    }

    /**
     * Tetapkan level semua data negatif (semua Polda dan yang tanpa wilayah) menurut peringkat skor nasional. Ini
     * satu-satunya penulis level data negatif; hanya baris yang levelnya berubah yang disimpan.
     * Alert yang dihitung sejak $sejak (datanya memang baru) disimpan biasa: riwayat, notifikasi naik level, dan
     * verifikasi ulang berjalan. Alert lain bergeser karena data lain masuk, jadi hanya dicatat di riwayat.
     * $jalankan = false hanya menghitung.
     *
     * @return array{jumlah: int, per_level: array<string, int>, batas: array<string, float>, berubah: int}
     */
    public function terapkanPeringkat(?\DateTimeInterface $sejak = null, bool $jalankan = true, string $sebab = 'Peringkat bergeser: '): array
    {
        $baris = Isu::query()->negatif()->select(['id', 'skor', 'level'])->withSum('sumber', 'engagement')->toBase()->get()->keyBy('id');
        $peringkat = self::peringkatDari($baris->map(fn ($b) => (float) $b->skor)->all(), $baris->map(fn ($b) => (int) $b->sumber_sum_engagement)->all());
        $batas = $pindah = [];
        foreach ($peringkat as $id => $level) {
            $batas[$level] = (float) $baris[$id]->skor; // urut dari teratas, jadi yang terakhir tertulis = skor terkecil level itu
            if ($baris[$id]->level !== $level) {
                $pindah[$id] = $level;
            }
        }
        $hasil = ['jumlah' => count($peringkat), 'per_level' => self::bagiJatah(count($peringkat)), 'batas' => $batas, 'berubah' => count($pindah)];
        if (! $jalankan) {
            return $hasil;
        }

        \Illuminate\Support\Facades\Cache::memo()->forever(self::KUNCI_PERINGKAT, ['jumlah' => $hasil['jumlah'], 'batas' => $batas, 'pada' => now()->toIso8601String()]);
        foreach (array_chunk(array_keys($pindah), 200) as $potong) {
            foreach (Isu::query()->whereKey($potong)->with('sumber')->get() as $isu) {
                // Dibandingkan per detik: dihitung_pada tersimpan tanpa mikrodetik, sedangkan $sejak (now()) membawanya.
                $this->simpanLevel($isu, LevelIsu::from($pindah[$isu->id]), ! ($sejak && $isu->dihitung_pada?->getTimestamp() >= $sejak->getTimestamp()), $sebab);
            }
        }

        return $hasil;
    }

    private function simpanLevel(Isu $isu, LevelIsu $level, bool $diam, string $sebab): void
    {
        $lama = $isu->level;
        $isu->level = $level;
        if ($diam) {
            // Tanpa event model (tanpa notifikasi), jadi jejak dan riwayat dicatat langsung, seperti terapkanKe().
            Isu::withoutEvents(fn () => $isu->save());
            \App\Services\Keputusan\LacakLevel::catat($isu);
            $isu->riwayatLevel()->create(['dari' => $lama, 'ke' => $level, 'dicatat_pada' => now(),
                'alasan' => \Illuminate\Support\Str::limit($sebab.$isu->alasanSingkat(), 300, '')]);

            return;
        }
        // Isu yang sudah diverifikasi masuk antrean lagi bila levelnya naik ke Tinggi/Kritis (pindahan dari IngestKonten::hitungUlang).
        if ($level->urutan() > $lama->urutan() && $level->urutan() >= LevelIsu::Tinggi->urutan() && $isu->status_verifikasi !== \App\Enums\StatusVerifikasi::Menunggu) {
            $isu->alasanPerubahan = "Level naik ke {$level->label()}, perlu diverifikasi ulang";
            $isu->status_verifikasi = \App\Enums\StatusVerifikasi::Menunggu;
        }
        $isu->save();
    }

    /**
     * Bukti di luar skor yang disyaratkan Tinggi dan Kritis: jangkauan nyata dan beratnya isi.
     * `dini`: postingan negatif yang dinilai -3 oleh Autonomus dan memuat kata berisiko; cukup untuk Tinggi walau
     * jangkauannya masih kecil, supaya kerusuhan yang baru muncul tidak tertahan di Sedang.
     *
     * @param  Collection<int, \App\Models\SumberKonten>  $sumber
     * @return array{kata: list<string>, berat: bool, dini: bool, jangkauan_kritis: bool, jangkauan_tinggi: bool, jangkauan: float, tanda_berat: int, batas: array<string, array{int, int}>}
     */
    private function bukti(Collection $sumber): array
    {
        $parameter = app(\App\Services\Konfigurasi\ParameterService::class);
        $kata = $this->daftarKata($parameter->nilai('kata_berisiko'));
        $berisiko = $sumber->sortByDesc('engagement')->take(self::POSTINGAN_DICEK)
            ->filter(fn ($s) => $s->sentimen !== 'positif' && self::kataBerisikoDi((string) $s->teks, $kata) !== [])->values();
        $negatif = $sumber->where('sentimen', 'negatif')->values();
        // Hanya -3 dari Autonomus (ditandai ringkasan_ai); skor leksikon bisa lebih rendah dari -3 hanya karena banyak kata.
        $beratAi = fn ($s) => $s->sentimen === 'negatif' && $s->ringkasan_ai !== null && (float) $s->skor_sentimen <= -3;
        $ambang = $this->skor->ambangAktif();
        $batas = ['tinggi' => [(int) $ambang['tinggi'], (int) $parameter->nilai('tinggi_tayangan')], 'kritis' => [(int) $ambang['kritis'], (int) $parameter->nilai('kritis_tayangan')]];
        $capai = fn (Collection $p, array $b) => (int) $p->sum('engagement') >= $b[0] || (int) $p->where('impresi_tersedia', true)->sum('impresi') >= $b[1];
        // Jangkauan sebagai angka 0–1 untuk skorTunggal(): batas Tinggi = 0,6 dan batas Kritis = 1, lurus di antaranya.
        $rasio = fn (int $n, int $t, int $k) => $n >= $k ? 1.0 : ($n >= $t ? 0.6 + 0.4 * ($n - $t) / max(1, $k - $t) : 0.6 * $n / max(1, $t));

        return [
            'kata' => self::kataBerisikoDi($berisiko->pluck('teks')->implode(' '), $kata),
            'berat' => $berisiko->contains('sentimen', 'negatif') || $negatif->contains($beratAi),
            'dini' => $berisiko->contains($beratAi),
            // Untuk skorTunggal(): 2 = Autonomus menilai postingan negatif memuat perkara berat (-3); 1 = kata berisiko di
            // postingan yang beratnya belum dinilai Autonomus (netral, tanpa label, atau belum dibaca); 0 = tidak ada.
            // Postingan negatif yang sudah dibaca Autonomus dan tidak diberi -3 tidak dihitung berat walau memuat katanya.
            // shortcut: Autonomus belum menilai berat postingan netral, jadi di sana daftar kata masih penentu; tambah
            // kolom "berat" di jawaban Autonomus bila kata seperti "tewas" di berita kecelakaan terlalu sering menaikkan level.
            'tanda_berat' => $negatif->contains($beratAi) ? 2
                : (int) $berisiko->contains(fn ($s) => ! ($s->sentimen === 'negatif' && $s->ringkasan_ai !== null)),
            'jangkauan_kritis' => $capai($negatif, $batas['kritis']),
            'jangkauan_tinggi' => $capai($sumber, $batas['tinggi']),
            'jangkauan' => round(max($rasio((int) $sumber->sum('engagement'), $batas['tinggi'][0], $batas['kritis'][0]),
                $rasio((int) $sumber->where('impresi_tersedia', true)->sum('impresi'), $batas['tinggi'][1], $batas['kritis'][1])), 4),
            'batas' => $batas,
        ];
    }

    /** Usulan 4 Desember 2026, baru untuk simulasi (ews:simulasi-skor): bobot tiga unsur dalam persen dan batas bawah level. */
    public const BOBOT_TUNGGAL = ['isi' => 40, 'jangkauan' => 35, 'berat' => 25];

    public const RENTANG_TUNGGAL = ['sedang' => 40, 'tinggi' => 60, 'kritis' => 90];

    /** Berat menurut daftar kata saja (tanda 1) dihitung sekian; berat menurut Autonomus di postingan negatif (tanda 2) penuh. */
    public const BERAT_SATU_TANDA = 0.6;

    /** Jangkauan paling banyak dihitung sekian selama komentarnya di bawah parameter komentar_minimal. */
    public const JANGKAUAN_TANPA_KOMENTAR = 0.5;

    /**
     * Usulan satu skor 0–100 yang sekaligus menentukan level; belum dipakai untuk level yang berjalan. Skor menimbang
     * tiga bukti, masing-masing 0–1, lalu level dibaca dari rentangnya saja:
     * - isi bermasalah: 1 bila ada postingan bernarasi negatif atau ada tanda berat; selain itu porsi komentar negatif
     *   (bila komentarnya sudah dibaca dan mencapai komentar_minimal). Skor Potensi Viral yang berjalan tidak dipakai
     *   di sini karena sudah memuat interaksi dan tayangan, yang di rumus ini dihitung sendiri sebagai jangkauan. Kabar kekerasan bernada netral tetap masalah:
     *   sentimen mengukur nada, bukan beratnya kejadian.
     * - jangkauan: 0,6 di batas Tinggi, 1 di batas Kritis; tanpa komentar minimal paling banyak 0,5, karena tayangan
     *   tanpa tanggapan belum membuktikan publik bereaksi.
     * - berat isi: dari bukti()['tanda_berat']. Penilaian Autonomus didahulukan; daftar kata hanya cadangan.
     *
     * Dengan bobot dan rentang bawaan, hal berikut berlaku untuk semua masukan (diuji menyeluruh di SimulasiSkorTest):
     * skor sama berarti level sama; bukti bertambah tidak pernah menurunkan skor; satu bukti saja tidak pernah Tinggi;
     * isi yang tidak bermasalah tidak pernah lebih dari Rendah; Kritis hanya bila ketiga bukti ada dan komentarnya cukup;
     * isi negatif yang dinilai berat oleh Autonomus langsung Tinggi tanpa menunggu jangkauan (peringatan dini).
     *
     * @param  array{mentah: array<string, ?float>, jumlah_komentar: int, komentar_dari: string, bukti: array<string, mixed>}  $bahan  dari bahan()
     * @param  array{isi: int, jangkauan: int, berat: int}  $bobot  persen, berjumlah 100
     * @param  array{sedang: int, tinggi: int, kritis: int}  $rentang
     * @return array{skor: float, level: LevelIsu, unsur: array{isi: float, jangkauan: float, berat: float}, komentar_cukup: bool}
     */
    public static function skorTunggal(array $bahan, array $bobot = self::BOBOT_TUNGGAL, array $rentang = self::RENTANG_TUNGGAL): array
    {
        $bukti = $bahan['bukti'];
        $tanda = (int) ($bukti['tanda_berat'] ?? 0);
        $cukup = (int) $bahan['jumlah_komentar'] >= (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('komentar_minimal');
        $komentar = $cukup && $bahan['komentar_dari'] === 'komentar' ? (float) $bahan['mentah']['komentar'] : 0.0;
        $unsur = [
            'isi' => 100 * max((float) ($bahan['mentah']['narasi'] ?? 0) > 0 || $tanda > 0 ? 1.0 : 0.0, $komentar),
            'jangkauan' => 100 * min((float) ($bukti['jangkauan'] ?? 0), $cukup ? 1.0 : self::JANGKAUAN_TANPA_KOMENTAR),
            'berat' => 100 * [0.0, self::BERAT_SATU_TANDA, 1.0][$tanda],
        ];
        $skor = round(array_sum(array_map(fn (string $k) => $bobot[$k] * $unsur[$k] / 100, array_keys($unsur))), 2);

        return ['skor' => $skor, 'unsur' => $unsur, 'komentar_cukup' => $cukup, 'level' => match (true) {
            $skor >= $rentang['kritis'] => LevelIsu::Kritis,
            $skor >= $rentang['tinggi'] => LevelIsu::Tinggi,
            $skor >= $rentang['sedang'] => LevelIsu::Sedang,
            default => LevelIsu::Rendah,
        }];
    }

    /** Sejak level ditetapkan peringkat (8 Desember 2026) tidak ada lagi syarat jangkauan atau isi berat, jadi prakiraan boleh sampai Kritis. */
    public function plafon(Collection $sumber): LevelIsu
    {
        return LevelIsu::Kritis;
    }

    /**
     * Kata berisiko yang benar-benar dikabarkan terjadi. Yang disangkal langsung ("tidak ada korban jiwa", "tanpa korban
     * jiwa", "tidak ada yang tewas", "korban jiwa nihil") tidak dihitung; penyangkalan yang jauh ("tidak bisa mencegah
     * bentrok") tetap dihitung.
     *
     * @param  list<string>  $kata  huruf kecil
     * @return list<string>
     */
    public static function kataBerisikoDi(string $teks, array $kata): array
    {
        $teks = mb_strtolower($teks);
        $sangkal = '(?:tidak|tak|tanpa|belum|bukan)\s+(?:(?:ada|terdapat|terjadi|menimbulkan|mengakibatkan|memakan|sampai)\s+)?(?:(?:yang|korban)\s+)?';

        return array_values(array_filter($kata, function (string $k) use ($teks, $sangkal) {
            $semua = substr_count($teks, $k);
            if ($semua === 0) {
                return false;
            }
            $q = preg_quote($k, '/');
            $disangkal = preg_match_all('/'.$sangkal.$q.'|'.$q.'\s+nihil|nihil\s+'.$q.'/u', $teks);

            return $semua > $disangkal;
        }));
    }

    /** Daftar kata berisiko dari Parameter `kata_berisiko`, huruf kecil. */
    public static function kataBerisiko(): array
    {
        return app(self::class)->daftarKata(app(\App\Services\Konfigurasi\ParameterService::class)->nilai('kata_berisiko'));
    }

    /** @return list<string> */
    private function daftarKata(mixed $nilai): array
    {
        return array_values(array_filter(array_map(fn ($k) => mb_strtolower(trim($k)), explode(',', (string) $nilai))));
    }

    /**
     * Bobot satu indikator digeser sekian poin; sisanya diambil dari (atau dibagi ke) indikator lain sebanding bobotnya,
     * dibulatkan tetap berjumlah 100. Sama dengan bobot asal bila tidak bisa digeser (sudah 0 atau 100).
     *
     * @param  array<string, int>  $bobot
     * @return array<string, int>
     */
    public static function geserBobot(array $bobot, string $kunci, int $poin): array
    {
        $baru = max(0, min(100, $bobot[$kunci] + $poin));
        $lain = array_diff_key($bobot, [$kunci => 0]);
        $jumlahLain = array_sum($lain);
        $sisa = 100 - $baru;
        $mentah = array_map(fn (int $v) => $jumlahLain > 0 ? $v / $jumlahLain * $sisa : $sisa / max(1, count($lain)), $lain);
        $bulat = array_map(fn (float $v) => (int) floor($v), $mentah);
        // Sisa pembulatan ke pecahan terbesar dulu supaya jumlahnya tepat 100.
        $pecahan = array_map(fn (float $v) => $v - floor($v), $mentah);
        arsort($pecahan);
        foreach (array_slice(array_keys($pecahan), 0, $sisa - array_sum($bulat)) as $k) {
            $bulat[$k]++;
        }

        return array_map(fn (string $k) => $k === $kunci ? $baru : $bulat[$k], array_combine(array_keys($bobot), array_keys($bobot)));
    }

    /**
     * Bahan analisis halaman Bobot skor, dihitung sekali jalan atas semua alert dengan bobot yang berlaku: berapa alert
     * punya data tiap indikator, berapa yang levelnya tidak ditentukan bobot, akibat menggeser tiap bobot 10 poin, dan
     * satu contoh perhitungan. Tidak menyimpan apa pun.
     *
     * @param  array<string, int>  $sekarang  bobot berlaku dalam persen
     * @param  iterable<list<array{0: int, 1: string, 2: float, 3: array<string, mixed>}>>  $potongan  dari BahanBobot
     */
    public function analisisBobot(array $sekarang, iterable $potongan): array
    {
        $parameter = app(\App\Services\Konfigurasi\ParameterService::class);
        $genting = fn (LevelIsu $l) => (int) ($l->urutan() >= LevelIsu::Tinggi->urutan());
        $skenario = [];
        foreach (array_keys($sekarang) as $k) {
            foreach ([10, -10] as $poin) {
                $bobot = self::geserBobot($sekarang, $k, $poin);
                $skenario[$k.':'.$poin] = ['kunci' => $k, 'poin' => $poin, 'bobot' => $bobot, 'bisa' => $bobot !== $sekarang, 'naik' => 0, 'turun' => 0, 'genting' => 0];
            }
        }
        $hasil = ['total' => 0, 'cakupan' => array_fill_keys(array_keys($sekarang), 0), 'hanya_narasi' => 0,
            'level' => array_fill_keys(['kritis', 'tinggi', 'sedang', 'rendah'], 0), 'skenario' => [], 'contoh' => null];
        $calon = null;
        // Level data negatif dari peringkat: skor tiap skenario dikumpulkan dulu, lalu diperingkat sendiri-sendiri.
        $tersimpan = [];
        $skorSkenario = array_fill_keys(array_keys($skenario), []);

        foreach ($potongan as $daftar) {
            foreach ($daftar as [$id, $levelLama, , $bahan]) {
                $dasar = $parameter->denganBobot($sekarang, fn () => $this->dariBahan($bahan));
                $hasil['total']++;
                $hasil['level'][$levelLama]++;
                $ada = array_filter($dasar['faktor'], fn ($v) => $v !== null);
                foreach (array_keys($ada) as $k) {
                    $hasil['cakupan'][$k] = ($hasil['cakupan'][$k] ?? 0) + 1;
                }
                $hasil['hanya_narasi'] += (int) (array_keys($ada) === ['narasi']);

                if ($dasar['negatif']) {
                    $tersimpan[$id] = LevelIsu::from($levelLama);
                    foreach ($skenario as $kode => $s) {
                        if ($s['bisa']) {
                            $skorSkenario[$kode][$id] = $parameter->denganBobot($s['bobot'], fn () => SkorEws::skorDari($bahan['mentah']));
                        }
                    }
                }

                // Contoh perhitungan: alert dengan indikator berdata terbanyak, lalu skor tertinggi.
                $nilai = [count($ada), $dasar['skor']];
                if ($calon === null || $nilai > $calon['nilai']) {
                    $calon = ['nilai' => $nilai, 'id' => $id, 'faktor' => $dasar['faktor'], 'skor' => $dasar['skor'], 'level' => $levelLama, 'alasan' => $dasar['alasan']];
                }
            }
        }
        foreach ($skorSkenario as $kode => $skor) {
            foreach (self::peringkatDari($skor) as $id => $level) {
                $level = LevelIsu::from($level);
                $skenario[$kode]['naik'] += (int) ($level->urutan() > $tersimpan[$id]->urutan());
                $skenario[$kode]['turun'] += (int) ($level->urutan() < $tersimpan[$id]->urutan());
                $skenario[$kode]['genting'] += $genting($level) - $genting($tersimpan[$id]);
            }
        }

        $hasil['skenario'] = $skenario;
        if ($calon !== null) {
            $isu = Isu::query()->with(['kejadian', 'sumber'])->find($calon['id']);
            $isu?->setRelation('sumberLevel', $isu->sumber);
            $hasil['contoh'] = \Illuminate\Support\Arr::except($calon, ['nilai']) + [
                'judul' => \Illuminate\Support\Str::limit((string) $isu?->judul(), 90),
                'bobot' => $parameter->denganBobot($sekarang, fn () => SkorEws::bobotEfektif($calon['faktor'])),
            ];
        }

        return $hasil;
    }

    /**
     * Level tiap alert seandainya bobot diganti, tanpa menyimpan apa pun. "sebelum" adalah level tersimpan saat bahan
     * disiapkan. Hanya skor dan level yang dihitung ulang dari bahan, jadi 60 ribu alert cukup sekitar satu detik.
     *
     * @param  array<string, int>  $persen
     * @param  iterable<list<array{0: int, 1: string, 2: float, 3: array<string, mixed>}>>  $potongan  dari BahanBobot
     * @return array{total: int, naik: int, turun: int, sebelum: array<string, int>, sesudah: array<string, int>}
     */
    public function simulasiBobot(array $persen, iterable $potongan): array
    {
        $kosong = array_fill_keys(['kritis', 'tinggi', 'sedang', 'rendah'], 0);
        $hasil = ['total' => 0, 'naik' => 0, 'turun' => 0, 'sebelum' => $kosong, 'sesudah' => $kosong, 'pindah' => [], 'contoh' => []];
        $urutan = fn (string $l) => LevelIsu::from($l)->urutan();
        // Contoh untuk dibahas: paling banyak lima yang naik dan lima yang turun, yang levelnya paling genting dulu.
        $calon = ['naik' => [], 'turun' => []];
        $pangkas = function (array $daftar) use ($urutan) {
            usort($daftar, fn ($a, $b) => [max($urutan($b['dari']), $urutan($b['ke'])), abs($b['skor_baru'] - $b['skor_lama'])]
                <=> [max($urutan($a['dari']), $urutan($a['ke'])), abs($a['skor_baru'] - $a['skor_lama'])]);

            return array_slice($daftar, 0, 5);
        };

        app(\App\Services\Konfigurasi\ParameterService::class)->denganBobot($persen, function () use (&$hasil, &$calon, $potongan, $pangkas) {
            // Level data negatif dari peringkat skor barunya; positif dan netral tetap tanpa level (Rendah).
            $baris = $skor = [];
            foreach ($potongan as $daftar) {
                foreach ($daftar as [$id, $levelLama, $skorLama, $bahan]) {
                    $baris[$id] = [$levelLama, $skorLama, SkorEws::skorDari($bahan['mentah'])];
                    if ($bahan['negatif'] ?? true) {
                        $skor[$id] = $baris[$id][2];
                    }
                }
            }
            $peringkat = self::peringkatDari($skor);
            foreach ($baris as $id => [$levelLama, $skorLama, $skorBaru]) {
                $lama = LevelIsu::from($levelLama);
                $baru = LevelIsu::from($peringkat[$id] ?? LevelIsu::Rendah->value);
                $hasil['total']++;
                $hasil['sebelum'][$lama->value]++;
                $hasil['sesudah'][$baru->value]++;
                $hasil['naik'] += (int) ($baru->urutan() > $lama->urutan());
                $hasil['turun'] += (int) ($baru->urutan() < $lama->urutan());
                if ($baru !== $lama) {
                    $kunci = $lama->value.'>'.$baru->value;
                    $hasil['pindah'][$kunci] = ($hasil['pindah'][$kunci] ?? 0) + 1;
                    $arah = $baru->urutan() > $lama->urutan() ? 'naik' : 'turun';
                    $calon[$arah][] = ['id' => $id, 'dari' => $lama->value, 'ke' => $baru->value, 'skor_lama' => round($skorLama), 'skor_baru' => round($skorBaru)];
                    if (count($calon[$arah]) >= 500) {
                        $calon[$arah] = $pangkas($calon[$arah]);
                    }
                }
            }
        });
        arsort($hasil['pindah']);

        $contoh = collect($pangkas($calon['naik']))->concat($pangkas($calon['turun']));
        $judul = Isu::query()->whereIn('id', $contoh->pluck('id'))->with(['kejadian', 'sumber'])->get()
            ->each(fn (Isu $i) => $i->setRelation('sumberLevel', $i->sumber))->mapWithKeys(fn (Isu $i) => [$i->id => $i->judul()]);
        $hasil['contoh'] = $contoh->map(fn ($b) => $b + ['judul' => \Illuminate\Support\Str::limit((string) $judul->get($b['id']), 90)])->values()->all();

        return $hasil;
    }

    /**
     * Hitung ulang semua alert di worker antrean, supaya tombol Simpan tidak menunggu puluhan ribu alert (lihat
     * HitungUlangLevel). Beberapa parameter yang diubah sekaligus cukup satu putaran: putaran lama berhenti sendiri.
     * Perintah artisan menghitung langsung karena tidak ada admin yang menunggu; pengujian lewat antrean (sync).
     */
    public function terapkanKeSemuaNanti(): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            $this->terapkanKeSemua();

            return;
        }

        \App\Jobs\HitungUlangLevel::mulai();
    }

    /**
     * Terapkan rumus dan ambang yang berlaku ke semua alert. Status verifikasi tidak diubah, supaya antrean
     * tidak banjir. Alert tanpa postingan tersimpan dilewati. $diam: tanpa notifikasi naik level (hitung ulang massal).
     *
     * @return int jumlah isu yang level atau skornya berubah
     */
    public function terapkanKeSemua(bool $diam = false): int
    {
        $berubah = 0;
        $setelah = 0;
        do {
            $hasil = $this->terapkanKeRentang($setelah, 1000, $diam);
            $berubah += $hasil['berubah'];
            $setelah = $hasil['terakhir'];
        } while ($setelah !== null);
        // Skor sudah mengikuti rumus yang berlaku; level data negatif ditetapkan dari peringkatnya (tanpa notifikasi).
        $berubah += $this->terapkanPeringkat(sebab: 'Parameter diubah: ')['berubah'];

        return $berubah;
    }

    /**
     * Terapkan rumus ke paling banyak $batas alert ber-id di atas $setelahId, urut id. Aman diulang: alert yang sudah
     * sesuai rumus tidak disimpan lagi, jadi notifikasi naik level tidak terkirim dua kali.
     *
     * @return array{diproses: int, berubah: int, terakhir: ?int} terakhir = id terakhir yang diproses, null bila sudah habis
     */
    public function terapkanKeRentang(int $setelahId, int $batas, bool $diam = false): array
    {
        $diproses = 0;
        $berubah = 0;
        $terakhir = $setelahId;
        $jalan = function () use (&$diproses, &$berubah, &$terakhir, $setelahId, $batas, $diam) {
            Isu::query()->has('mention')->where('id', '>', $setelahId)->with('sumber')
                ->chunkById(min(200, $batas), function ($daftar) use (&$diproses, &$berubah, &$terakhir, $batas, $diam) {
                    foreach ($daftar as $isu) {
                        $berubah += (int) $this->terapkanKe($isu, $diam);
                        $terakhir = $isu->id;
                        if (++$diproses >= $batas) {
                            return false;
                        }
                    }
                });
        };
        // Level yang berubah di sini karena parameter atau ambang diubah admin; riwayatnya diberi awalan.
        Isu::$awalanAlasanLevel = 'Parameter diubah: ';
        try {
            $diam ? Isu::withoutEvents($jalan) : $jalan();
        } finally {
            Isu::$awalanAlasanLevel = null;
        }

        return ['diproses' => $diproses, 'berubah' => $berubah, 'terakhir' => $diproses >= $batas ? $terakhir : null];
    }

    /** @return bool level atau skornya berubah */
    private function terapkanKe(Isu $isu, bool $diam): bool
    {
        $hasil = $this->analisis($isu->sumber);
        $isu->fill(['level' => $hasil['negatif'] ? $isu->level : $hasil['level'], 'skor' => $hasil['skor'],
            'faktor' => $hasil['faktor'] + array_intersect_key((array) $isu->faktor, array_flip(['impresi', 'sentimen']))]);

        // Rincian indikator ikut disimpan walau skornya sama, supaya tabel rincian cocok dengan rumus yang berlaku.
        if (! $isu->isDirty()) {
            return false;
        }
        $jejak = $isu->isDirty(['level', 'skor']);
        $lama = $isu->isDirty('level') ? $isu->getOriginal('level') : null;
        $isu->save();
        // Mode diam mematikan event model, jadi jejak dan riwayat level dicatat langsung di sini (tanpa notifikasi).
        if ($diam && $jejak) {
            \App\Services\Keputusan\LacakLevel::catat($isu);
        }
        if ($diam && $lama !== null) {
            $isu->riwayatLevel()->create(['dari' => $lama, 'ke' => $isu->level, 'dicatat_pada' => now(),
                'alasan' => \Illuminate\Support\Str::limit(Isu::$awalanAlasanLevel.$isu->alasanSingkat(), 300, '')]);
        }

        return $jejak;
    }
}
