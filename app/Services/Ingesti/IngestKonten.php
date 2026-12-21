<?php

namespace App\Services\Ingesti;

use App\Contracts\SumberKontenAdapter;
use App\Enums\LevelIsu;
use App\Enums\Platform;
use App\Models\Isu;
use App\Models\KamusSlang;
use App\Models\KataKunci;
use App\Models\Mention;
use App\Models\SumberKonten;
use App\Models\Satuan;
use App\Services\Ews\AnomaliDeteksi;
use App\Services\Ews\LevelOtomatis;
use App\Services\Entitas\EntitasLeksikon;
use App\Services\Sentimen\SentimenLeksikon;
use App\Services\Teks\BahasaIndonesia;
use App\Services\Teks\NormalisasiSlang;
use App\Services\Teks\PromoJudi;
use App\Services\Wilayah\PenentuWilayah;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Siklus pengambilan konten (PRD bagian 5 fase 1–2, bagian 12). Untuk setiap kata kunci aktif
 * dan setiap platform: ambil konten, bersihkan teks, buang duplikat, kaitkan ke isu, lalu hitung ulang skor.
 */
class IngestKonten
{
    /**
     * Pengambilan Specific mengisinya dengan larik kosong: tiap postingan yang cocok, baru maupun yang sudah tersimpan,
     * dicatat id-nya untuk rangkuman hasil. Null (bawaan) berarti tidak dicatat.
     *
     * @var list<int>|null
     */
    public static ?array $cocok = null;

    public function __construct(
        private readonly SumberKontenAdapter $sumber,
        private readonly SentimenLeksikon $sentimen,
        private readonly EntitasLeksikon $entitas,
        private readonly NormalisasiSlang $slang,
        private readonly PenentuWilayah $wilayah,
        private readonly PengaturanAi $pengaturanAi,
        private readonly KlasifikasiAi $klasifikasiAi,
        private readonly LevelOtomatis $level,
        private readonly KendaliPengambilan $kendali,
        private readonly AnomaliDeteksi $anomali,
    ) {}

    /** Siklus ($sekarang) yang percobaan ulang pengelompokannya sudah jalan; jalankan() dipanggil sekali per kata kunci. */
    private ?string $ulangKejadianPada = null;

    /**
     * @param  array<string, array>|null  $dataset  Konten pengambilan data yang sudah dibaca, dikelompokkan per platform.
     * @param  array<int, Platform>|null  $platformPilihan  Batasi siklus ke platform yang diminta.
     * @param  list<string>|null  $akunInstagram  Handle akun resmi: Instagram diambil dari akun-akun ini, bukan dari pencarian kata kunci.
     * @param  string|null  $asal  'cepat' untuk ambil cepat; hanya ditulis pada postingan dan alert yang baru dibuat.
     * @return array{baru: int, duplikat: int, isu: int, per_platform: array<string, array{berhasil: int, gagal: int, item: int, dipertahankan: int}>}
     */
    public function jalankan(?CarbonInterface $sekarang = null, ?KataKunci $pilihan = null, ?array $dataset = null, ?array $platformPilihan = null, ?int $lookbackJam = null, ?string $kataPencarian = null, string|array|null $cakupanKode = null, ?array $akunInstagram = null, ?string $asal = null): array
    {
        $sekarang ??= now();
        $sejak = $sekarang->copy()->subHours($lookbackJam ?? (int) config('ews.interval_jam'));
        $statistik = ['baru' => 0, 'duplikat' => 0, 'isu' => 0, 'per_platform' => []];
        $jatah = app(JatahWilayah::class);
        $penyaring = app(SentimenCnn::class);
        $this->slang->muat(KamusSlang::where('aktif', true)->pluck('baku', 'bentuk'));
        // Cakupan: satu atau beberapa kode Polda (null = seluruh Indonesia). Konten di luar semua path ini dibuang.
        $cakupanPath = $cakupanKode === null ? null
            : Satuan::query()->whereIn('kode', (array) $cakupanKode)->pluck('path')->filter(fn ($path) => is_string($path) && $path !== '')->values()->all();
        if ($cakupanPath === []) {
            throw new \RuntimeException('Wilayah '.implode(', ', (array) $cakupanKode).' belum tersedia; konten tidak diimpor.');
        }

        $autonomusDiharapkan = $dataset !== null || config('ews.sumber.driver') === 'apify';
        $konfigurasiAi = $autonomusDiharapkan ? $this->pengaturanAi->aktif() : null;
        // Siklus rutin memanggil dengan dataset per kata kunci; status tetap dicatat agar Autonomus mati tidak diam-diam.
        if ($autonomusDiharapkan) {
            app(StatusPengambilan::class)->catatStatusAi($konfigurasiAi ? null : $this->pengaturanAi->alasanNonaktif());
        }
        $topikAi = $konfigurasiAi ? KataKunci::query()->whereNotNull('topik')->distinct()->orderBy('topik')->pluck('topik')->all() : [];
        $satuanAi = $konfigurasiAi ? Satuan::query()->where('aktif', true)->whereNotIn('jenis', ['mabes', Satuan::INSTANSI])
            ->when($cakupanPath !== null, fn ($query) => $query->where(function ($dalam) use ($cakupanPath) {
                foreach ($cakupanPath as $path) {
                    $dalam->orWhere('path', 'like', $path.'%');
                }
            }))
            ->orderBy('kode')->get(['id', 'kode', 'nama', 'jenis', 'path'])->keyBy('kode') : collect();
        $pilihanWilayahAi = $satuanAi->pluck('nama', 'kode')->all();

        foreach ($pilihan ? [$pilihan] : KataKunci::where('aktif', true)->get() as $kata) {
            $idBaru = [];
            $izin = $this->kendali->daftarIzin();

            foreach ($platformPilihan ?? Platform::cases() as $platform) {
                $statistik['per_platform'][$platform->value] ??= ['berhasil' => 0, 'gagal' => 0, 'item' => 0, 'dipertahankan' => 0];
                if (! $this->kendali->aktifMenurut($izin, $platform)) {
                    $statistik['per_platform'][$platform->value]['nonaktif'] = true;

                    continue;
                }
                try {
                    $konten = match (true) {
                        $dataset !== null => $dataset[$platform->value] ?? [],
                        $platform === Platform::Instagram && $akunInstagram !== null =>
                            app(ApifySumberKonten::class)->instagramAkunResmi($akunInstagram, $sejak),
                        default => $this->sumber->cari($kataPencarian ?? $kata->kata, $platform, $sejak),
                    };
                    $statistik['per_platform'][$platform->value]['berhasil']++;
                } catch (JatahKreditHabis $galat) {
                    $statistik['per_platform'][$platform->value]['dilewati'] = ($statistik['per_platform'][$platform->value]['dilewati'] ?? 0) + 1;
                    $statistik['per_platform'][$platform->value]['dilewati_kuota'] = ($statistik['per_platform'][$platform->value]['dilewati_kuota'] ?? 0) + 1;
                    $statistik['per_platform'][$platform->value]['alasan_kuota'] = Str::limit($galat->getMessage(), 200);

                    continue;
                } catch (\Throwable $galat) {
                    $statistik['per_platform'][$platform->value]['gagal']++;
                    $statistik['per_platform'][$platform->value]['galat'] = Str::limit($galat->getMessage(), 200);
                    if (in_array($galat->getCode(), [401, 403], true)) {
                        $this->kendali->nonaktifkanKarenaDitolak($platform, $galat->getCode());
                    }
                    Log::error("Pengambilan {$platform->value} untuk kata kunci \"".($kataPencarian ?? $kata->kata)."\" gagal: ".$galat->getMessage());
                    continue;
                }
                foreach ($konten as $item) {
                    $statistik['per_platform'][$platform->value]['item']++;
                    // Pencarian mention (@handle): yang ditulis akun instansi bukan mention dan bukan suara warga.
                    if (str_starts_with((string) $kataPencarian, '@') && ($item['penulis_instansi'] ?? false)) {
                        continue;
                    }
                    $teks = $this->bersihkan($item['teks']);
                    // Media online sudah dibatasi gl/hl Indonesia; media sosial disaring dari konten luar negeri.
                    // Aksara asing selalu dibuang di sini. Bahasa asing beraksara Latin dinilai autonomus di bawah.
                    if ($platform !== Platform::MediaOnline && ! BahasaIndonesia::aksaraLatin($teks)) {
                        continue;
                    }
                    // Promo judi yang menumpang kata kunci dibuang di semua jalur, sebelum penilaian autonomus dibayar.
                    if (PromoJudi::cocok(($item['judul'] ?? '').' '.$teks)) {
                        $statistik['per_platform'][$platform->value]['promo'] = ($statistik['per_platform'][$platform->value]['promo'] ?? 0) + 1;

                        continue;
                    }
                    // Varian tautan (www/m., query, garis miring akhir) menunjuk postingan yang sama.
                    $tautanAsli = $item['tautan'];
                    if ($platform !== Platform::MediaOnline) {
                        $item['tautan'] = self::bakukanTautan($item['tautan']);
                    }
                    // Teks sama hanya berarti salinan pada berita (satu artikel bisa punya beberapa tautan). Di media
                    // sosial tiap tautan adalah postingan sendiri, walau captionnya sama atau kosong.
                    $samaBilaTeksSama = $platform === Platform::MediaOnline && $teks !== '';
                    $hash = hash('sha256', $platform->value.'|'.$teks.($samaBilaTeksSama ? '' : '|'.$item['tautan']));
                    $baku = $this->slang->normalisasi($teks);
                    $konteksWilayah = trim(($item['judul'] ?? '').' '.$baku);
                    $wilayah = $this->wilayah->tentukan($konteksWilayah, $cakupanPath);

                    if ($cakupanPath !== null && $wilayah !== null && ! $this->wilayahDalamPath($wilayah, $cakupanPath)) {
                        continue;
                    }

                    // Baris lama tersimpan dengan tautan dan hash sebelum dibakukan: cocokkan keduanya supaya tidak ganda.
                    $hashAsli = hash('sha256', $platform->value.'|'.$teks.($samaBilaTeksSama ? '' : '|'.$tautanAsli));
                    $ada = SumberKonten::where('platform', $platform->value)
                        ->whereIn('tautan', array_unique([$item['tautan'], $tautanAsli]))->first()
                        ?? SumberKonten::whereIn('hash_konten', array_unique([$hash, $hashAsli]))->first();
                    // Dilewati jatah wilayah di siklus sebelumnya: jangan bayar penilaian autonomusnya lagi.
                    if (! $ada && $jatah->pernahDilewati($hash)) {
                        continue;
                    }
                    // Kunci wilayah Indonesia: konten berbahasa asing dibuang sebelum autonomus (hemat kuota), juga bila autonomus akan menjawab indonesia=true.
                    if (! $ada && BahasaIndonesia::dominanAsing(trim(($item['judul'] ?? '').' '.$teks))) {
                        $statistik['per_platform'][$platform->value]['asing'] = ($statistik['per_platform'][$platform->value]['asing'] ?? 0) + 1;

                        continue;
                    }
                    $hasilAi = null;
                    // Penyaring cepat menilai tiap postingan baru, lalu autonomus memvalidasinya (9 Des 2026): hasil autonomus yang dipakai,
                    // termasuk tanda perlu ditangani Polri. Keputusan penyaring (yakin netral/positif/lain, bukan media online) hanya cadangan
                    // bila autonomus gagal atau kuotanya habis.
                    $cnn = $konfigurasiAi && ! $ada ? $penyaring->nilai($teks) : null;
                    $tanpaAi = $cnn !== null && $cnn['yakin'] && $cnn['label'] !== 'negatif' && $platform !== Platform::MediaOnline && $penyaring->bolehMemutuskan();
                    if ($konfigurasiAi && ! $ada) {
                        $hasilAi = $this->klasifikasiAi->klasifikasi($konfigurasiAi, $item['judul'] ?? '', $teks, $topikAi,
                            $cakupanPath === null ? $this->wilayah->pilihanAi($satuanAi, $konteksWilayah) : $pilihanWilayahAi);
                        // Saringan kata umum tidak menangkap bahasa asing beraksara Latin yang memuat kata kunci
                        // (mis. "polisi" dalam bahasa Swahili); autonomus yang menilainya, dan konten itu tidak disimpan.
                        if (isset($hasilAi['penilaian']) && $cnn !== null) {
                            $hasilAi['penilaian']['cnn'] = $cnn;
                        }
                        if (($hasilAi['indonesia'] ?? true) === false) {
                            continue;
                        }
                        // Promo judi tanpa jargon yang lolos saringan kata dinilai autonomus; tidak disimpan.
                        if (($hasilAi['promosi_judi'] ?? false) === true) {
                            $statistik['per_platform'][$platform->value]['promo'] = ($statistik['per_platform'][$platform->value]['promo'] ?? 0) + 1;

                            continue;
                        }
                        $wilayah = $satuanAi->get($hasilAi['wilayah'] ?? '')?->id ?? $wilayah;
                        // Saran tujuan: bila kode wilayah dan teks tidak menunjuk satuan, coba nama tempat yang dibaca autonomus.
                        if ($wilayah === null && filled($hasilAi['lokasi'] ?? null)) {
                            $wilayah = $this->wilayah->tentukan($this->bersihkan((string) $hasilAi['lokasi']), $cakupanPath);
                        }
                    } elseif ($ada && $konfigurasiAi) {
                        $wilayah = $ada->isu()->whereNotNull('isu.satuan_wilayah_id')
                            ->orderBy('isu.id')->value('isu.satuan_wilayah_id') ?? $wilayah;
                    }

                    // Tanpa penilaian autonomus (mati, kuota habis, atau gagal) saringan kata umum yang berlaku, seperti semula.
                    // Postingan yang sudah tersimpan tidak dinilai ulang.
                    if ($hasilAi === null && ! $ada && $platform !== Platform::MediaOnline && ! BahasaIndonesia::cocok($teks)) {
                        continue;
                    }
                    // Tanpa hasil autonomus (timeout, kuota, respons tak valid), sentimen dikosongkan (menunggu penilaian, lihat ews:klasifikasi-ulang --menunggu); dihitung agar terlihat di log.
                    if ($konfigurasiAi && ! $ada && $hasilAi === null) {
                        $statistik['per_platform'][$platform->value]['ai_gagal'] = ($statistik['per_platform'][$platform->value]['ai_gagal'] ?? 0) + 1;
                    }
                    // Autonomus gagal, penyaring yakin: bentuknya sama dengan hasil autonomus, supaya sentimen dan jejak penilaian tersimpan lewat jalur yang sama.
                    if ($tanpaAi && $hasilAi === null) {
                        $awal = ['sentimen' => $cnn['label'], 'skor' => $cnn['label'] === 'positif' ? 1 : 0,
                            'dasar' => 'Dinilai penyaring otomatis dengan keyakinan '.round($cnn['peluang'] * 100).'%, tanpa penilaian autonomus.'];
                        $hasilAi = ['sentimen' => $awal['sentimen'], 'skor_sentimen' => $awal['skor'],
                            'penilaian' => ['awal' => $awal, 'ulang' => null, 'pemicu' => null, 'cnn' => $cnn]];
                    }

                    // Akun resmi tanpa nama tempat dikaitkan ke satuan pemiliknya, juga di mode nasional.
                    if ($wilayah === null && ! empty($item['akun_resmi_satuan'])) {
                        $wilayahAkun = $this->satuanId($item['akun_resmi_satuan']);
                        if ($wilayahAkun !== null && ($cakupanPath === null || $this->wilayahDalamPath($wilayahAkun, $cakupanPath))) {
                            $wilayah = $wilayahAkun;
                        }
                    }

                    if ($cakupanPath !== null) {
                        // Tanpa lokasi tetap disimpan (wilayahnya dipilih Mabes di Antrean alert); yang jelas di daerah lain dibuang.
                        if ($wilayah !== null && ! $this->wilayahDalamPath($wilayah, $cakupanPath)) {
                            continue;
                        }
                    }
                    $statistik['per_platform'][$platform->value]['dipertahankan']++;

                    if ($ada) {
                        $metrikTerbaru = array_filter([
                            'engagement' => $item['engagement'] ?? null,
                            'jumlah_suka' => $item['suka'] ?? null,
                            'jumlah_komentar' => $item['komentar'] ?? null,
                            'jumlah_repost' => $item['repost'] ?? null,
                            'gambar_url' => $item['gambar'] ?? null,
                        ], fn ($jumlah) => $jumlah !== null);
                        // Item tanpa angka interaksi sama sekali tidak boleh mengosongkan engagement yang sudah tersimpan.
                        if (! ($item['engagement_tersedia'] ?? true)) {
                            unset($metrikTerbaru['engagement']);
                        }
                        if (! empty($item['impresi_tersedia'])) {
                            $metrikTerbaru['impresi'] = $item['impresi'];
                            $metrikTerbaru['impresi_tersedia'] = true;
                        }
                        if ($metrikTerbaru !== []) {
                            $ada->update($metrikTerbaru);
                        }

                        // Konten yang sama bisa cocok dengan kata kunci lain: tetap dikaitkan ke isu kata kunci ini.
                        $statistik['duplikat']++;
                        $idBaru[] = ['id' => $ada->id, 'wilayah' => $wilayah, 'akun_resmi' => $item['akun_resmi'], 'akun_resmi_satuan' => $item['akun_resmi_satuan'] ?? null, 'penulis_instansi' => $item['penulis_instansi'] ?? false, 'jenis' => $item['jenis']];
                        continue;
                    }

                    $skorAi = $hasilAi['skor_sentimen'] ?? null;
                    // Kamus hanya untuk sumber lokal tanpa Autonomus; di jalur Autonomus, kosong = menunggu penilaian (kolom skor tidak boleh null, jadi 0).
                    $sentimen = $skorAi !== null ? $this->sentimen->dariAi($hasilAi['sentimen'] ?? null, $skorAi)
                        : ($autonomusDiharapkan ? ['label' => null, 'skor' => 0] : $this->sentimen->nilai($baku));
                    $entitas = $this->entitas->temukan($baku);
                    // Negatif dan mention akun resmi selalu masuk; yang lain menunggu jatah wilayahnya (JatahWilayah).
                    $penting = $sentimen['label'] === 'negatif' || ! empty($item['akun_resmi_satuan']) || str_starts_with((string) $kataPencarian, '@');
                    if ($jatah->lewati($wilayah, $penting)) {
                        $jatah->ingatDilewati($hash);

                        continue;
                    }

                    try {
                        // Transaksi bersarang = savepoint: insert yang gagal tidak meracuni transaksi luar di Postgres.
                        $sumber = DB::transaction(fn () => SumberKonten::create([
                            'platform' => $platform->value,
                            'tautan' => $item['tautan'],
                            'akun' => $item['akun'],
                            'hash_konten' => $hash,
                            'teks' => $teks,
                            'sentimen' => $sentimen['label'],
                            'skor_sentimen' => $sentimen['skor'],
                            'topik' => $hasilAi['topik'] ?? $kata->topik,
                            'ringkasan_ai' => $hasilAi['ringkasan'] ?? null,
                            'lokasi_ai' => $hasilAi['lokasi'] ?? null,
                            ...$this->kolomPenilaian($hasilAi['penilaian'] ?? null),
                            'entitas' => $entitas,
                            'impresi' => $item['impresi'],
                            'impresi_tersedia' => $item['impresi_tersedia'] ?? false,
                            'engagement' => $item['engagement'],
                            'jumlah_suka' => $item['suka'] ?? null,
                            'jumlah_komentar' => $item['komentar'] ?? null,
                            'jumlah_repost' => $item['repost'] ?? null,
                            'gambar_url' => $item['gambar'] ?? null,
                            'diambil_pada' => $item['diambil_pada'],
                            'asal' => $asal,
                        ]));
                    } catch (UniqueConstraintViolationException) {
                        // Proses lain menyimpan postingan yang sama setelah pencarian di atas: perlakukan sebagai duplikat.
                        $ada = SumberKonten::whereIn('hash_konten', array_unique([$hash, $hashAsli]))->first()
                            ?? SumberKonten::where('platform', $platform->value)->where('tautan', $item['tautan'])->firstOrFail();
                        $statistik['duplikat']++;
                        $idBaru[] = ['id' => $ada->id, 'wilayah' => $wilayah, 'akun_resmi' => $item['akun_resmi'], 'akun_resmi_satuan' => $item['akun_resmi_satuan'] ?? null, 'penulis_instansi' => $item['penulis_instansi'] ?? false, 'jenis' => $item['jenis']];
                        continue;
                    }

                    $statistik['baru']++;
                    $statistik['per_platform'][$platform->value]['baru'] = ($statistik['per_platform'][$platform->value]['baru'] ?? 0) + 1;
                    $jatah->catat($wilayah);
                    $idBaru[] = ['id' => $sumber->id, 'baru' => true, 'wilayah' => $wilayah, 'akun_resmi' => $item['akun_resmi'], 'akun_resmi_satuan' => $item['akun_resmi_satuan'] ?? null, 'penulis_instansi' => $item['penulis_instansi'] ?? false, 'jenis' => $item['jenis']];
                }
            }

            if ($idBaru === []) {
                continue;
            }
            if (self::$cocok !== null) {
                self::$cocok = [...self::$cocok, ...array_column($idBaru, 'id')];
            }

            // Satu alert per postingan. Postingan yang sudah punya alert tidak dibuatkan alert kedua,
            // juga bila cocok dengan kata kunci lain; alertnya hanya dihitung ulang dengan angka terbaru.
            foreach (collect($idBaru)->unique('id') as $baris) {
                // Postingan yang baru disimpan siklus ini pasti belum punya alert.
                $daftar = isset($baris['baru']) ? collect() : Isu::query()->whereHas('mention', fn ($q) => $q->where('sumber_konten_id', $baris['id']))->get();

                if ($daftar->isEmpty()) {
                    $isu = Isu::create([
                        'kata_kunci_id' => $kata->id, 'satuan_wilayah_id' => $baris['wilayah'] ?: null,
                        'ringkasan' => $kata->kata, 'faktor' => [], 'skor' => 0, 'level' => LevelIsu::Rendah, 'asal' => $asal,
                    ]);
                    Mention::create([
                        'isu_id' => $isu->id, 'sumber_konten_id' => $baris['id'],
                        // Penulis bukan instansi tetapi menyebut @akun resmi = mention ('tag'); 'langsung' tetap untuk karya akun resmi.
                        'jenis' => (! empty($baris['akun_resmi_satuan']) && ! $baris['penulis_instansi']) ? 'tag' : ($baris['akun_resmi'] ? 'langsung' : $baris['jenis']), 'akun_resmi_satuan_id' => $this->satuanId($baris['akun_resmi_satuan'] ?? null),
                    ]);
                    if ($konfigurasiAi) {
                        app(\App\Services\Isu\KejadianService::class)->kelompokkan(
                            $isu, (string) SumberKonten::whereKey($baris['id'])->value('teks'), $konfigurasiAi, $sekarang);
                    }
                    // Notifikasi yang gagal tidak boleh menggagalkan penyimpanan.
                    if (isset($baris['baru'])) {
                        rescue(fn () => app(\App\Services\Notifikasi\NotifikasiService::class)->beritahuKapolri(SumberKonten::findOrFail($baris['id'])));
                    }
                    $daftar->push($isu->setRelation('kataKunci', $kata));
                }

                foreach ($daftar as $isu) {
                    $this->hitungUlang($isu, $sekarang);
                    $statistik['isu']++;
                }
            }
        }

        // Alert yang dulu gagal dikelompokkan (autonomus gagal, kuota, batas waktu) dicoba lagi tiap siklus;
        // tanpa ini judulnya tetap potongan kalimat postingan. Alert siklus ini sudah dicoba di atas.
        if ($konfigurasiAi && $this->ulangKejadianPada !== $sekarang->toIso8601String()) {
            $this->ulangKejadianPada = $sekarang->toIso8601String();
            Isu::query()->whereNull('kejadian_id')->where('created_at', '>=', $sekarang->copy()->subDays(3))
                ->where('created_at', '<', now()->subMinutes(5))->latest('id')->limit(10)->with('sumber')->get()
                ->each(fn (Isu $isu) => app(\App\Services\Isu\KejadianService::class)
                    ->kelompokkan($isu, (string) $isu->sumber->first()?->teks, $konfigurasiAi, $sekarang));
        }

        if ($statistik['isu'] > 0) {
            $this->level->terapkanPeringkat($sekarang);
        }

        return $statistik;
    }

    public static function bakukanTautan(string $tautan): string
    {
        $bagian = parse_url(trim($tautan));

        if (! isset($bagian['scheme'], $bagian['host'])) {
            return $tautan;
        }

        $host = preg_replace('/^(www|m)\./', '', strtolower($bagian['host']));
        // Pencarian Threads mengembalikan threads.com, pembaca tautan threads.net: satu postingan, satu tautan.
        $host = $host === 'threads.net' ? 'threads.com' : $host;
        $port = isset($bagian['port']) ? ':'.$bagian['port'] : '';

        // Query dibuang (utm_*, igsh, dll.), kecuali parameter yang menjadi identitas postingan (YouTube ?v=, Facebook ?story_fbid=).
        parse_str($bagian['query'] ?? '', $query);
        $identitas = http_build_query(array_intersect_key($query, array_flip(['v', 'story_fbid', 'fbid', 'id'])));

        return strtolower($bagian['scheme']).'://'.$host.$port.rtrim($bagian['path'] ?? '', '/').($identitas === '' ? '' : '?'.$identitas);
    }

    /**
     * Hitung skor Potensi Viral (porsi negatif komentar, tayangan, share) dari seluruh mention isu, lalu simpan skor dan level.
     */
    public function hitungUlang(Isu $isu, CarbonInterface $sekarang): void
    {
        $sumber = $isu->sumber()->get();

        if ($sumber->isEmpty()) {
            return;
        }

        $impresi = (int) $sumber->where('impresi_tersedia', true)->sum('impresi');

        $sentimen = [
            'positif' => $sumber->where('sentimen', 'positif')->count(),
            'netral' => $sumber->where('sentimen', 'netral')->count(),
            'negatif' => $sumber->where('sentimen', 'negatif')->count(),
        ];
        $hasil = $this->level->analisis($sumber);
        $lonjakan = (bool) $this->anomali->deteksi($isu, $sekarang, $sumber);

        // Level data negatif ditetapkan peringkat nasional (LevelOtomatis::terapkanPeringkat) setelah skor tersimpan;
        // verifikasi ulang saat naik ke Tinggi/Kritis ikut pindah ke sana. Di sini hanya positif/netral (tanpa level).
        $isu->fill([
            'skor' => $hasil['skor'],
            'level' => $hasil['negatif'] ? $isu->level : $hasil['level'],
            'anomali_pada' => $lonjakan ? ($isu->anomali_pada ?? $sekarang) : $isu->anomali_pada,
            'faktor' => $hasil['faktor'] + ['impresi' => $impresi, 'sentimen' => $sentimen],
            'dihitung_pada' => $sekarang,
        ]);
        // Ringkasan memakai dihitung_pada yang baru; disimpan bersama dalam satu update.
        $isu->ringkasan = app(\App\Services\Ringkasan\RingkasanIsu::class)->susun($isu, $sumber);
        $isu->save();
    }

    /**
     * Id satuan dari nama akun resmi yang terdeteksi. Null bila nama kosong atau satuan belum ada di database.
     */
    public function satuanId(?string $nama): ?int
    {
        if ($nama === null) {
            return null;
        }

        // Nama Polres bisa sama di dua Polda (Banjar); config akun resmi menentukan Polda pemiliknya.
        $kodePolda = collect(\App\Services\Ingesti\AkunResmi::satuan())->firstWhere('nama', $nama)['polda'] ?? null;
        $path = $kodePolda === null ? null : Satuan::query()->where('kode', $kodePolda)->where('jenis', 'polda')->value('path');

        return Satuan::query()->where('nama', $nama)
            ->when($path, fn ($query) => $query->where('path', 'like', $path.'%'))
            ->value('id');
    }

    /** @param  list<string>  $path */
    private function wilayahDalamPath(int $wilayahId, array $path): bool
    {
        $wilayahPath = Satuan::query()->whereKey($wilayahId)->value('path');

        return is_string($wilayahPath) && collect($path)->contains(fn (string $awal) => str_starts_with($wilayahPath, $awal));
    }

    private function bersihkan(string $teks): string
    {
        $teks = preg_replace('~https?://\S+~u', '', $teks) ?? $teks;
        $teks = mb_strtolower($teks);

        return trim(preg_replace('/\s+/u', ' ', $teks) ?? $teks);
    }

    /** Kolom jejak penilaian Autonomus: dasar akhir, dua tahap, pemicu cek ulang, apakah penilai kedua mengubah hasil, dan tanda perlu ditangani Polri. */
    public static function kolomPenilaian(?array $penilaian): array
    {
        if ($penilaian === null) {
            return [];
        }
        $awal = $penilaian['awal'];
        $ulang = $penilaian['ulang'];

        return [
            'penilaian_ai' => $penilaian,
            'cek_ulang' => $ulang === null ? null : $penilaian['pemicu'],
            'cek_ulang_berubah' => $ulang === null ? null : ($ulang['sentimen'] !== $awal['sentimen'] || $ulang['skor'] !== $awal['skor']),
            'perlu_polri' => $penilaian['perlu_polri'] ?? null,
        ];
    }
}
