<?php

namespace App\Services\Ingesti;

use App\Enums\Platform;
use App\Models\MetrikPostingan;
use App\Models\SumberKonten;
use App\Services\Konfigurasi\ParameterService;
use App\Services\Sentimen\SentimenLeksikon;
use App\Services\Teks\NormalisasiSlang;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Ambil komentar postingan yang jumlah komentarnya bertambah, nilai nadanya, dan kumpulkan hitungan negatifnya.
 * Dijalankan dari pantau viral (tiap jam). Berbayar, jadi mati sampai dinyalakan di menu Parameter.
 */
class KomentarNegatif
{
    public function __construct(
        private readonly ApifySumberKonten $apify,
        private readonly SentimenLeksikon $sentimen,
        private readonly NormalisasiSlang $slang,
        private readonly ParameterService $parameter,
        private readonly IngestKonten $ingest,
    ) {}

    /**
     * @param  Collection<int, SumberKonten>  $calon
     * @return array{dicek: int, gagal: int, galat: ?string, diperbarui: list<SumberKonten>, melonjak: list<SumberKonten>}
     */
    public function periksa(Collection $calon, CarbonInterface $sekarang): array
    {
        $hasil = ['dicek' => 0, 'gagal' => 0, 'galat' => null, 'diperbarui' => [], 'melonjak' => []];

        if (! $this->parameter->nilai('komentar_aktif')) {
            return $hasil;
        }

        $minimal = (int) $this->parameter->nilai('komentar_minimal');
        $maks = (int) $this->parameter->nilai('komentar_maks_per_postingan');
        $berisiko = array_filter(array_map(fn ($k) => mb_strtolower(trim($k)), explode(',', (string) $this->parameter->nilai('kata_berisiko'))));
        $penting = fn (SumberKonten $s) => $s->sentimen === 'negatif' || \App\Services\Ews\LevelOtomatis::kataBerisikoDi((string) $s->teks, array_values($berisiko)) !== [];
        // Frasa wajib (ews.komentar.wajib_kata): semua katanya ada di teks, urutan bebas ("Kapolri Jenderal Suyudi" cocok).
        $frasa = array_filter(array_map(fn ($f) => preg_split('/\s+/', mb_strtolower(trim($f)), -1, PREG_SPLIT_NO_EMPTY), explode(',', (string) config('ews.komentar.wajib_kata'))));
        $wajib = function (SumberKonten $s) use ($frasa): bool {
            $teks = mb_strtolower((string) $s->teks);
            foreach ($frasa as $kata) {
                if (array_filter($kata, fn ($k) => ! preg_match('/(?<![\p{L}\p{N}])'.preg_quote($k, '/').'(?![\p{L}\p{N}])/u', $teks)) === []) {
                    return true;
                }
            }

            return false;
        };
        // Hanya postingan yang cukup ramai, komentarnya bertambah, jatah komentarnya belum habis, dan penting: dinilai
        // negatif oleh Autonomus atau memuat kata berisiko. Komentar postingan lain tidak dibeli.
        $terpilih = $calon
            ->filter(fn (SumberKonten $s) => config("ews.komentar.aktor.{$s->platform}") && $s->tautanPublik() !== null
                && (int) $s->komentar_ditagih < $maks && (int) $s->jumlah_komentar > (int) $s->komentar_jumlah_dicek
                && ($wajib($s) || ((int) $s->jumlah_komentar >= $minimal && $penting($s))))
            // Yang dinilai Autonomus paling berat dulu (skor -3, -2, -1), lalu yang hanya memuat kata berisiko; di dalamnya yang paling ramai.
            // Postingan berfrasa wajib paling depan.
            ->sortBy(fn (SumberKonten $s) => [$wajib($s) ? 0 : 1, $s->sentimen === 'negatif' ? (int) $s->skor_sentimen : 0, -(int) $s->engagement])
            ->take((int) $this->parameter->nilai('komentar_postingan_per_putaran'));
        $kurs = (float) $this->parameter->nilai('apify_kurs_idr_per_usd');
        $anggaran = (float) $this->parameter->nilai('komentar_anggaran_bulanan_idr');
        $harian = ApifyBudget::batasHarianUsd() * (float) config('ews.anggaran.komentar') * $kurs;

        // shortcut: satu run per postingan, berurutan; kelompokkan per platform bila batas per putaran dinaikkan jauh.
        foreach ($terpilih as $sumber) {
            $n = min((int) $this->parameter->nilai('komentar_per_postingan'), $maks - (int) $sumber->komentar_ditagih);
            $biaya = $n / 1000 * $this->harga($sumber->platform) * $kurs;
            if ($this->pengeluaranSejak($sekarang->copy()->timezone('Asia/Jakarta')->startOfMonth()->utc(), $kurs) + $biaya > $anggaran) {
                $hasil['galat'] = 'Anggaran komentar bulan ini habis.';

                break;
            }
            // Postingan mahal (TikTok) bisa tidak muat di sisa hari ini sementara yang lebih murah masih muat.
            if ($this->pengeluaranSejak($sekarang->copy()->timezone('Asia/Jakarta')->startOfDay()->utc(), $kurs) + $biaya > $harian) {
                $hasil['galat'] = 'Jatah komentar hari ini habis.';

                continue;
            }

            try {
                $ambil = ApifyBudget::sebagai('komentar', fn () => $this->ambil($sumber, $n));
            } catch (PermitApifyDitolak $galat) {
                $hasil['galat'] = $galat->getMessage();

                break;
            } catch (Throwable $galat) {
                report($galat);
                $hasil['gagal']++;
                $hasil['galat'] = mb_substr($galat->getMessage(), 0, 200);

                continue;
            }

            if ($this->simpan($sumber, $ambil['komentar'], $ambil['ditagih'], $sekarang)) {
                $hasil['melonjak'][] = $sumber;
            }
            $hasil['diperbarui'][] = $sumber;
            $hasil['dicek']++;
        }

        return $hasil;
    }

    private function harga(string $platform): float
    {
        return (float) config("ews.komentar.harga_per_1000_usd.{$platform}", 0);
    }

    /**
     * Perkiraan biaya komentar sejak $sejak (rupiah): komentar ditagih seumur postingan yang dicek sejak itu x harga.
     * Postingan yang mulai dicek sebelumnya ikut terhitung penuh, jadi perkiraannya cenderung lebih tinggi.
     */
    /** $sejak harus UTC: binding query tidak mengonversi zona waktu, sedangkan kolom disimpan dalam UTC. */
    private function pengeluaranSejak(CarbonInterface $sejak, float $kurs): float
    {
        $jumlah = SumberKonten::query()->where('komentar_dicek_pada', '>=', $sejak)
            ->groupBy('platform')->selectRaw('platform, sum(komentar_ditagih) as total')->toBase()->pluck('total', 'platform');

        return $jumlah->sum(fn ($total, $platform) => $total / 1000 * $this->harga($platform)) * $kurs;
    }

    /** @return array{komentar: list<array{kunci: string, teks: string, akun: ?string, akun_resmi_satuan: ?string, menyebut_satuan?: ?string, tautan: ?string}>, ditagih: int} */
    private function ambil(SumberKonten $sumber, int $jumlah): array
    {
        $platform = Platform::from($sumber->platform);
        $tautan = $sumber->tautanPublik();
        $input = match ($platform) {
            Platform::X => ['repliesOf' => [$tautan], 'maxItems' => $jumlah],
            Platform::Instagram => ['directUrls' => [$tautan], 'resultsLimit' => $jumlah],
            Platform::TikTok => ['postURLs' => [$tautan], 'commentsPerPost' => $jumlah, 'maxRepliesPerComment' => 0],
            Platform::Facebook => ['startUrls' => [['url' => $tautan]], 'resultsLimit' => $jumlah, 'includeNestedComments' => false],
            Platform::YouTube => ['startUrls' => [['url' => $tautan]], 'maxComments' => $jumlah],
            Platform::Threads => ['startUrls' => [['url' => $tautan]], 'includeReplies' => true, 'maxReplies' => $jumlah],
            default => throw new RuntimeException("Komentar belum didukung untuk {$platform->value}."),
        };
        $baris = collect($this->apify->runMentah($platform, (string) config("ews.komentar.aktor.{$platform->value}"), $input, $jumlah));

        if ($baris->isNotEmpty() && $baris->every(fn (array $b) => ! empty($b['error']) || ! empty($b['errorCode']))) {
            throw new RuntimeException('Komentar '.Platform::label($platform->value).' tidak dapat diambil.');
        }
        // Aktor Threads mengembalikan satu item per postingan dengan balasan di kunci "replies".
        if ($platform === Platform::Threads) {
            $baris = $baris->flatMap(fn (array $b) => (array) ($b['replies'] ?? []));
        }

        $komentar = [];
        // Layanan pengambilan data menagih semua item yang dikembalikan, termasuk yang dibuang di bawah dan yang sudah tersimpan.
        $ditagih = $baris->count();
        foreach ($baris->take($jumlah) as $b) {
            $teks = is_array($b) ? ($b['text'] ?? $b['comment'] ?? null) : null;
            // X: baris yang bukan balasan adalah postingannya sendiri.
            if (! is_string($teks) || trim($teks) === '' || ($platform === Platform::X && ($b['isReply'] ?? true) === false)) {
                continue;
            }
            $akun = $this->akun($b);
            $komentar[] = [
                'kunci' => sha1((string) ($b['cid'] ?? $b['commentId'] ?? $b['id'] ?? mb_strtolower($teks))),
                'teks' => $teks, 'akun' => $akun, 'akun_resmi_satuan' => $this->apify->satuanUntukHandle($akun),
                // Komentar warga yang men-tag @akun resmi (mention); yang ditulis akun resmi tidak dihitung.
                'menyebut_satuan' => $this->apify->satuanUntukHandle($akun) === null ? $this->apify->satuanAkunResmi(null, $teks) : null,
                'tautan' => $this->tautanKomentar($platform, (string) $tautan, $b),
            ];
        }

        return ['komentar' => $komentar, 'ditagih' => $ditagih];
    }

    /**
     * Tautan langsung ke satu komentar bila platformnya mendukung (4 Des 2026). Instagram tidak punya tautan komentar
     * publik yang andal, jadi null: tampilan memakai tautan postingan. Data dari aktor, maka hanya http(s).
     * shortcut: TikTok ?comment_id= tidak didokumentasikan TikTok (hanya disebut penyedia API pihak ketiga); uji coba,
     * kembalikan ke null bila tautannya tidak membuka komentarnya.
     */
    private function tautanKomentar(Platform $platform, string $post, array $b): ?string
    {
        $siap = fn ($u) => is_string($u) && filter_var($u, FILTER_VALIDATE_URL) && in_array(parse_url($u, PHP_URL_SCHEME), ['http', 'https'], true)
            && rtrim($u, '/') !== rtrim($post, '/') && mb_strlen($u) <= 500 ? $u : null;
        $id = (string) ($b['cid'] ?? $b['commentId'] ?? $b['id'] ?? '');
        $id = preg_match('/^[A-Za-z0-9_.:-]{1,100}$/', $id) ? $id : '';
        $tambah = fn (string $kunci) => $siap($post.(str_contains($post, '?') ? '&' : '?').$kunci.'='.rawurlencode($id));

        return match ($platform) {
            Platform::Facebook => $siap($b['commentUrl'] ?? null) ?? (ctype_digit($id) ? $tambah('comment_id') : null),
            Platform::YouTube => $id !== '' ? $tambah('lc') : null,
            Platform::X => $siap($b['url'] ?? $b['twitterUrl'] ?? null) ?? (ctype_digit($id) ? 'https://x.com/i/status/'.$id : null),
            Platform::Threads => $siap($b['url'] ?? $b['permalink'] ?? null),
            Platform::TikTok => ctype_digit($id) ? $tambah('comment_id') : null,
            default => null,
        };
    }

    /** Handle penulis: kandidat non-kosong pertama, tanpa @ dan huruf kecil. */
    private function akun(array $b): ?string
    {
        foreach (['uniqueId', 'ownerUsername', 'authorUsername', 'username', 'author', 'author.userName', 'author.username', 'user.screen_name', 'user.username', 'profileName'] as $kunci) {
            $nilai = data_get($b, $kunci);
            if (is_string($nilai) && ($handle = mb_strtolower(ltrim(trim($nilai), '@'))) !== '') {
                return mb_substr($handle, 0, 150);
            }
        }

        return null;
    }

    /** Simpan komentar baru dan hitungannya; true bila komentar negatif melonjak sejak pengecekan sebelumnya. */
    private function simpan(SumberKonten $sumber, array $komentar, int $ditagih, CarbonInterface $sekarang): bool
    {
        $sebelum = $sumber->komentar_negatif;
        $satuan = [];
        $baris = [];
        $ada = DB::table('komentar_postingan')->where('sumber_konten_id', $sumber->id)->whereIn('kunci', array_column($komentar, 'kunci'))->pluck('kunci')->flip();
        // Komentar lama yang terbaca lagi mendapat tautannya bila dulu tersimpan tanpa tautan.
        foreach ($komentar as $k) {
            if (isset($ada[$k['kunci']]) && ($k['tautan'] ?? null) !== null) {
                DB::table('komentar_postingan')->where('sumber_konten_id', $sumber->id)->where('kunci', $k['kunci'])->whereNull('tautan')->update(['tautan' => $k['tautan']]);
            }
        }
        $komentar = array_values(array_filter($komentar, fn (array $k) => ! isset($ada[$k['kunci']])));
        $ai = $this->labelAi($komentar, (string) $sumber->teks);
        // shortcut: cadangan kamus menilai kalimat lepas tanpa konteks postingan ("betul banget" tidak terbaca negatif); cukup selama autonomus menyala dan kuotanya cukup.
        foreach ($komentar as $i => $k) {
            $label = $ai[$i] ?? $this->sentimen->nilai($this->slang->normalisasi($k['teks']))['label'];
            $nama = $k['akun_resmi_satuan'];
            if ($nama !== null && ! array_key_exists($nama, $satuan)) {
                $satuan[$nama] = $this->ingest->satuanId($nama);
            }
            $menyebut = $k['menyebut_satuan'] ?? null;
            if ($menyebut !== null && ! array_key_exists($menyebut, $satuan)) {
                $satuan[$menyebut] = $this->ingest->satuanId($menyebut);
            }
            $baris[] = ['sumber_konten_id' => $sumber->id, 'kunci' => $k['kunci'], 'sentimen' => $label, 'negatif' => $label === 'negatif',
                'sentimen_oleh' => isset($ai[$i]) ? 'autonomus' : 'kamus',
                'akun' => $k['akun'], 'akun_resmi_satuan_id' => $nama === null ? null : $satuan[$nama],
                'menyebut_satuan_id' => $menyebut === null ? null : $satuan[$menyebut],
                'teks_sidik' => sha1(trim(preg_replace('/\s+/u', ' ', mb_strtolower($k['teks'])))),
                'teks' => $label === 'negatif' ? mb_substr($k['teks'], 0, 300) : null, 'tautan' => $k['tautan'] ?? null, 'diambil_pada' => $sekarang];
        }
        DB::table('komentar_postingan')->insertOrIgnore($baris);

        $hitung = $this->hitung($sumber->id);
        $sumber->update([
            'komentar_jumlah_dicek' => (int) $sumber->jumlah_komentar,
            'komentar_dicek_pada' => $sekarang,
            'komentar_ditagih' => (int) $sumber->komentar_ditagih + $ditagih,
        ] + ($hitung['dicek'] === 0 ? [] : ['komentar_dicek' => $hitung['dicek'], 'komentar_negatif' => $hitung['negatif'], 'komentar_positif' => $hitung['positif']]));

        MetrikPostingan::where('sumber_konten_id', $sumber->id)->latest('id')->first()?->update(['komentar_negatif' => $sumber->komentar_negatif]);

        return $sebelum !== null && $sumber->komentar_negatif - $sebelum >= (int) config('ews.komentar.kenaikan');
    }

    /**
     * Label autonomus per komentar baru (indeks sama dengan $komentar); kosong untuk yang tidak terjawab.
     * Kuota dicatat KlasifikasiAi::kirim; satu kegagalan (kuota habis, galat, jawaban tidak sah) menghentikan Autonomus untuk sisa putaran ini.
     *
     * @return array<int, string>
     */
    private function labelAi(array $komentar, string $postingan): array
    {
        $konfigurasi = $komentar === [] ? null : app(PengaturanAi::class)->aktif();
        $label = [];
        if ($konfigurasi === null) {
            return $label;
        }
        foreach (array_chunk(array_column($komentar, 'teks'), 40, true) as $potong) {
            $hasil = app(KlasifikasiAi::class)->sentimenKomentar($konfigurasi, array_values($potong), $postingan);
            if ($hasil === null) {
                break;
            }
            foreach (array_keys($potong) as $n => $indeks) {
                $label[$indeks] = $hasil[$n];
            }
        }

        return $label;
    }

    /**
     * Hitungan satu postingan dari komentar tersimpan. Netral dan tanpa nilai diabaikan; akun resmi satuan bukan
     * opini publik sehingga dikecualikan; satu akun dihitung sekali dengan sentimen komentar terbarunya (id terbesar);
     * komentar tanpa akun dihitung satu per satu. dicek = semua baris tersimpan.
     *
     * @return array{negatif: int, positif: int, dicek: int}
     */
    public function hitung(int $sumberKontenId): array
    {
        $dasar = DB::table('komentar_postingan')->where('sumber_konten_id', $sumberKontenId);
        $dicek = (clone $dasar)->count();
        $perAkun = [];
        $entri = [];

        // shortcut: dibaca ke PHP supaya portabel (SQLite/Postgres); sampai beberapa ribu baris per postingan (maks 5.000 per parameter).
        foreach ((clone $dasar)->whereNull('akun_resmi_satuan_id')->whereIn('sentimen', ['negatif', 'positif'])->orderBy('id')->get(['id', 'akun', 'sentimen']) as $baris) {
            if ($baris->akun === null) {
                $entri[$baris->id] = $baris;
            } else {
                $perAkun[$baris->akun] = $baris;
            }
        }
        foreach ($perAkun as $baris) {
            $entri[$baris->id] = $baris;
        }
        $jumlah = array_count_values(array_column($entri, 'sentimen'));

        return ['negatif' => $jumlah['negatif'] ?? 0, 'positif' => $jumlah['positif'] ?? 0, 'dicek' => $dicek];
    }
}
