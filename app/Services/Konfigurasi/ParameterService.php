<?php

namespace App\Services\Konfigurasi;

use App\Enums\Hak;
use App\Models\Pengaturan;
use App\Models\Pengguna;
use App\Services\Audit\AuditLogger;
use App\Services\Ews\LevelOtomatis;
use App\Support\Token;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Parameter sistem yang dapat diubah Super Admin lewat halaman Admin > Parameter.
 * Nilai tersimpan di tabel pengaturan (kunci `param.<nama>`). Bila belum pernah diubah, dipakai nilai config/ews.php.
 * Setiap parameter hanya dapat diubah sekali per bulan (sama dengan aturan konfigurasi lain), kecuali yang
 * bertanda `bebas` (pengambilan data, anggaran, dan aturan level komentar), yang bisa diubah kapan saja.
 * Parameter bertanda `token` disimpan dalam rupiah/USD tetapi ditampilkan dan diisi dalam token (App\Support\Token).
 */
class ParameterService
{
    public const DEFINISI = [
        'sla_jam' => [
            'label' => 'Batas waktu respons',
            'tipe' => 'int', 'min' => 1, 'max' => 720, 'satuan' => 'jam',
            'config' => 'ews.sla_jam',
            'keterangan' => 'Batas waktu tiap tiket. Tiket dieskalasi saat lewat batas ini, lalu sekali lagi saat lewat 2 kali batas.',
        ],
        'sla_peringatan_menit' => [
            'label' => 'Pengingat sebelum batas waktu',
            'tipe' => 'int', 'min' => 1, 'max' => 1440, 'satuan' => 'menit',
            'config' => 'ews.sla_peringatan_menit',
            'keterangan' => 'Pengingat ke piket dan petugas sebelum batas waktu habis.',
        ],
        'tiket_batas_menit' => [
            'label' => 'Batas membuat tiket dari peringatan dini',
            'tipe' => 'int', 'min' => 15, 'max' => 1440, 'satuan' => 'menit',
            'config' => 'ews.tiket_batas_menit',
            'keterangan' => 'Peringatan dini yang belum jadi tiket setelah waktu ini ditandai terlambat di Dasbor dan Data Sentimen. Command Center diingatkan sekali.',
        ],
        'bonus_kolaborasi' => [
            'label' => 'Bonus kolaborasi media',
            'tipe' => 'int', 'min' => 0, 'max' => 50, 'satuan' => 'poin',
            'config' => 'ews.bonus_kolaborasi',
            'keterangan' => 'Poin tambahan untuk tiket yang ditangani bersama penggiat media.',
        ],
        'sentimen_ambang_negatif' => [
            'label' => 'Batas sentimen negatif',
            'tipe' => 'int', 'min' => -100, 'max' => -1, 'satuan' => 'skor',
            'config' => 'ews.sentimen.ambang_negatif',
            'keterangan' => 'Skor ini ke bawah dianggap negatif. Jangan di bawah −3, skor terendah autonomus.',
        ],
        'sentimen_ambang_positif' => [
            'label' => 'Batas sentimen positif',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => 'skor',
            'config' => 'ews.sentimen.ambang_positif',
            'keterangan' => 'Skor ini ke atas dianggap positif. Jangan di atas +3, skor tertinggi autonomus.',
        ],
        'ews_kritis' => [
            'bebas' => true,
            'label' => 'Kritis bila skor Potensi Viral minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => '%',
            'config' => 'ews.skor_ews.kritis',
            'keterangan' => 'Skor dihitung dari nilai tiap indikator dikali bobotnya. Lihat Langkah 1 di halaman ini.',
        ],
        'ews_tinggi' => [
            'bebas' => true,
            'label' => 'Tinggi bila skor Potensi Viral minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => '%',
            'config' => 'ews.skor_ews.tinggi',
            'keterangan' => 'Harus di bawah batas Kritis.',
        ],
        'ews_sedang' => [
            'bebas' => true,
            'label' => 'Sedang bila skor Potensi Viral minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => '%',
            'config' => 'ews.skor_ews.sedang',
            'keterangan' => 'Harus di bawah batas Tinggi. Di bawahnya Rendah.',
        ],
        'kritis_tayangan' => [
            'bebas' => true,
            'label' => 'Kritis butuh tayangan minimal',
            'tipe' => 'int', 'min' => 1000, 'max' => 1000000000, 'satuan' => 'tayangan',
            'config' => 'ews.kritis_tayangan.di_atas',
            'keterangan' => 'Kritis hanya bila postingan negatif mencapai tayangan ini (atau batas interaksi Kritis) dan isinya berat: kekerasan, korban, kerusuhan, atau pelanggaran berat.',
        ],
        'tinggi_tayangan' => [
            'bebas' => true,
            'label' => 'Tayangan postingan ramai',
            'tipe' => 'int', 'min' => 1000, 'max' => 1000000000, 'satuan' => 'tayangan',
            'config' => 'ews.tinggi_tayangan',
            'keterangan' => 'Postingan dengan tayangan sebanyak ini dihitung ramai. Makin ramai, makin tinggi skornya.',
        ],
        'kritis_negatif_persen' => [
            'sembunyi' => true,
            'label' => 'Kritis lewat tayangan: porsi negatif minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => '%',
            'config' => 'ews.kritis_tayangan.negatif_minimal_persen',
            'keterangan' => 'Porsi postingan negatif yang dibutuhkan untuk Kritis lewat tayangan.',
        ],
        'kata_berisiko' => [
            'label' => 'Kata berisiko tinggi',
            'tipe' => 'teks', 'min' => 1, 'max' => 1000, 'satuan' => 'kata dipisah koma',
            'config' => 'ews.kata_berisiko',
            'keterangan' => 'Postingan yang memuat kata ini ikut dibaca komentarnya, walau belum negatif.',
        ],
        'wilayah_pengambilan' => [
            'label' => 'Wilayah pengambilan data',
            'tipe' => 'teks', 'min' => 1, 'max' => 1000, 'satuan' => 'kode Polda dipisah koma',
            'config' => 'ews.wilayah_pengambilan', 'bebas' => true,
            'keterangan' => 'Konten dari luar Polda ini tidak disimpan. Konten tanpa lokasi tetap disimpan. Isi kode Polda (contoh METRO-JAYA, JATIM) atau SEMUA.',
        ],
        'retensi_aktif' => [
            'label' => 'Hapus konten lama otomatis',
            'bebas' => true, // sakelar darurat: penghapusan malam harus bisa dihentikan tanpa menunggu bulan depan
            'tipe' => 'bool', 'satuan' => '',
            'config' => null, 'default' => false,
            'keterangan' => 'Bila aktif, tiap malam konten yang sudah lewat masa simpan dihapus. Yang dihapus hanya bulan yang arsipnya sudah diunduh. Nonaktif sampai ada keputusan Mabes.',
        ],
        'retensi_konten_hari' => [
            'label' => 'Masa simpan konten',
            'tipe' => 'int', 'min' => 30, 'max' => 3650, 'satuan' => 'hari',
            'config' => null, 'default' => 365,
            'keterangan' => 'Lama konten disimpan. Tiket tidak pernah dihapus.',
        ],
        'kredit_paket' => [
            'bebas' => true,
            'label' => 'Kredit paket 3 bulan',
            'tipe' => 'int', 'min' => 0, 'max' => 1000000000, 'satuan' => 'kredit',
            'config' => 'ews.kredit_paket',
            'keterangan' => 'Total kredit untuk 3 bulan. Isi 0 untuk menyembunyikan.',
        ],
        'apify_anggaran_bulanan_idr' => [
            'bebas' => true,
            'token' => 'rupiah',
            'label' => 'Batas kredit per bulan',
            'tipe' => 'int', 'min' => 0, 'max' => 1000000000, 'satuan' => 'kredit',
            'config' => 'services.apify.budget.monthly_idr',
            'keterangan' => 'Batas kredit pengambilan per bulan. Batas di akun pengambilan data harus sama atau lebih rendah. Kalau lebih tinggi, pengambilan berhenti.',
        ],
        'apify_kurs_idr_per_usd' => [
            // Hanya lewat config/.env: tidak tampil dan tidak bisa diubah di halaman Parameter.
            'sembunyi' => true,
            'label' => 'Kurs rupiah per USD',
            'tipe' => 'int', 'min' => 1000, 'max' => 100000, 'satuan' => 'rupiah',
            'config' => 'services.apify.budget.idr_per_usd',
            'keterangan' => 'Untuk mengubah anggaran rupiah ke USD (mata uang tagihan pengambilan data).',
        ],
        'apify_batas_harian_usd' => [
            'bebas' => true,
            'token' => 'usd',
            'label' => 'Batas kredit per hari',
            'tipe' => 'desimal', 'min' => 0.01, 'max' => 1000, 'satuan' => 'kredit',
            'config' => 'services.apify.budget.daily_usd',
            'keterangan' => 'Bila kredit hari ini (WIB) mencapai angka ini, pengambilan berhenti sampai besok. Sebagian disisihkan untuk Ambil data sekarang; sisanya untuk pengambilan otomatis, dibagi per jam.',
        ],
        'apify_batas_per_run_usd' => [
            'bebas' => true,
            'token' => 'usd',
            'label' => 'Batas kredit per pengambilan',
            'tipe' => 'desimal', 'min' => 0.01, 'max' => 1000, 'satuan' => 'kredit',
            'config' => 'services.apify.budget.run_cap_usd',
            'keterangan' => 'Satu pengambilan berhenti di angka ini. Naikkan bila kata kunci atau hasilnya banyak.',
        ],
        'komentar_aktif' => [
            'bebas' => true,
            'label' => 'Level dari komentar negatif (berbayar)',
            'tipe' => 'bool', 'satuan' => '',
            'config' => 'ews.komentar.aktif',
            'keterangan' => 'Bila nyala, komentar diambil tiap jam dan persen komentar negatif ikut menentukan level. Memakai kredit. Mengubahnya menghitung ulang level semua sentimen.',
        ],
        'komentar_kritis_persen' => [
            'sembunyi' => true,
            'bebas' => true,
            'label' => 'Kritis bila komentar negatif minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => '%',
            'config' => 'ews.komentar.kritis_persen',
            'keterangan' => 'Persen komentar negatif dari gabungan komentar positif dan negatif. Komentar netral tidak dihitung.',
        ],
        'komentar_tinggi_persen' => [
            'sembunyi' => true,
            'bebas' => true,
            'label' => 'Tinggi bila komentar negatif minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => '%',
            'config' => 'ews.komentar.tinggi_persen',
            'keterangan' => 'Persen komentar negatif. Harus di bawah batas Kritis.',
        ],
        'komentar_sedang_persen' => [
            'sembunyi' => true,
            'bebas' => true,
            'label' => 'Sedang bila komentar negatif minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 100, 'satuan' => '%',
            'config' => 'ews.komentar.sedang_persen',
            'keterangan' => 'Persen komentar negatif. Harus di bawah batas Tinggi. Di bawahnya Rendah.',
        ],
        'komentar_minimal' => [
            'bebas' => true,
            'label' => 'Jumlah komentar positif/negatif minimal',
            'tipe' => 'int', 'min' => 1, 'max' => 1000, 'satuan' => 'komentar',
            'config' => 'ews.komentar.minimal',
            'keterangan' => 'Di bawah jumlah ini, komentar postingan tidak diambil. Tidak lagi membatasi level: level ditetapkan dari peringkat skor.',
        ],
        'komentar_per_postingan' => [
            'bebas' => true,
            'label' => 'Komentar diambil per postingan',
            'tipe' => 'int', 'min' => 10, 'max' => 5000, 'satuan' => 'komentar',
            'config' => 'ews.komentar.per_postingan',
            'keterangan' => 'Per pengecekan, tidak melebihi batas per postingan.',
        ],
        'komentar_maks_per_postingan' => [
            'bebas' => true,
            'label' => 'Batas komentar per postingan',
            'tipe' => 'int', 'min' => 10, 'max' => 5000, 'satuan' => 'komentar',
            'config' => 'ews.komentar.maks_per_postingan',
            'keterangan' => 'Total komentar dari satu postingan. Setelah tercapai, tidak diambil lagi.',
        ],
        'komentar_anggaran_bulanan_idr' => [
            'bebas' => true,
            'token' => 'rupiah',
            'label' => 'Batas kredit komentar per bulan',
            'tipe' => 'int', 'min' => 0, 'max' => 100000000, 'satuan' => 'kredit',
            'config' => 'ews.komentar.anggaran_bulanan_idr',
            'keterangan' => 'Kredit bulanan khusus komentar. Bila habis, komentar berhenti diambil sampai bulan depan.',
        ],
        'komentar_postingan_per_putaran' => [
            'bebas' => true,
            'label' => 'Postingan diambil komentarnya per jam',
            'tipe' => 'int', 'min' => 1, 'max' => 500, 'satuan' => 'postingan',
            'config' => 'ews.komentar.postingan_per_putaran',
            'keterangan' => 'Didahulukan yang komentarnya paling banyak bertambah.',
        ],
        'mention_akun_per_putaran' => [
            'bebas' => true,
            'label' => 'Akun resmi dicari mention-nya per jam',
            'tipe' => 'int', 'min' => 0, 'max' => 50, 'satuan' => 'akun',
            'config' => 'ews.mention.akun_per_putaran',
            'keterangan' => 'Postingan yang men-tag akun resmi Polda/Polres dicari bergilir; akun pusat selalu ikut. Satu akun dicari di tiap platform yang punya handle. 0 = tidak dicari.',
        ],
        'apify_maks_item' => [
            'bebas' => true,
            'label' => 'Hasil per kata kunci per platform',
            'tipe' => 'int', 'min' => 1, 'max' => 100000, 'satuan' => 'konten',
            'config' => 'services.apify.budget.max_items',
            'keterangan' => 'Konten yang diminta tiap kata kunci. Makin besar, makin banyak kredit dan panggilan autonomus.',
        ],
        'ews_baru_per_jam' => [
            'bebas' => true,
            'label' => 'Postingan baru per jam',
            'tipe' => 'int', 'min' => 1, 'max' => 10000, 'satuan' => 'postingan',
            'config' => 'ews.sumber.baru_per_jam',
            'keterangan' => 'Pengambilan tiap jam diulang sampai sebanyak ini postingan baru tersimpan, atau berhenti bila kredit habis atau sudah '.\App\Console\Commands\IngestKontenCommand::BATAS_MENIT_SIKLUS.' menit.',
        ],
        'ews_pantau_maks' => [
            'bebas' => true,
            'label' => 'Postingan dipantau per putaran',
            'tipe' => 'int', 'min' => 0, 'max' => 100000, 'satuan' => 'postingan',
            'config' => 'ews.pantau.maks',
            'keterangan' => 'Postingan lama yang dibuka ulang untuk melihat kenaikan angkanya. Isi 0 untuk mematikan.',
        ],
        'ews_live_komentar' => [
            'bebas' => true,
            'label' => 'Komentar live per pengecekan',
            'tipe' => 'int', 'min' => 1, 'max' => 100000, 'satuan' => 'komentar',
            'config' => 'ews.live.komentar_per_cek',
            'keterangan' => 'Komentar live YouTube yang dibaca per siaran tiap pengecekan.',
        ],
        'ai_kuota_harian' => [
            'label' => 'Kuota panggilan autonomus per hari',
            'tipe' => 'int', 'min' => 0, 'max' => 1000000, 'satuan' => 'panggilan',
            'config' => null, 'default' => 0, 'bebas' => true, // kuota harian perlu bisa disesuaikan kapan saja (permintaan 4 Des 2026)
            'keterangan' => 'Setelah kuota hari ini (WIB) habis, sentimen dinilai dengan kamus kata. Isi 0 untuk tanpa batas.',
        ],
    ];

    private const AWAL = 'param.';

    private const KUNCI_BOBOT = 'param.skor_bobot';

    /** Parameter yang mengubah level alert yang sudah ada, sehingga semua alert dihitung ulang saat disimpan. */
    public const KUNCI_HITUNG_ULANG = ['ews_kritis', 'ews_tinggi', 'ews_sedang', 'kritis_tayangan', 'tinggi_tayangan', 'kata_berisiko', 'komentar_aktif', 'komentar_minimal'];

    /** @var array<string, int>|false|null bobot tersimpan dalam persen; false = belum pernah diubah (pakai config) */
    private array|false|null $bobotTersimpan = null;

    /** @var array<string, int|bool|float|string> nilai yang sudah dibaca dalam permintaan ini */
    private array $memo = [];

    public function __construct(private readonly AuditLogger $audit) {}

    public function nilai(string $kunci): mixed
    {
        return $this->memo[$kunci] ??= $this->baca($this->definisi($kunci), Pengaturan::find(self::AWAL.$kunci));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function daftar(): array
    {
        // Semua parameter tersimpan dibaca dalam satu kueri.
        $tersimpan = Pengaturan::query()->whereIn('kunci', array_map(fn (string $kunci) => self::AWAL.$kunci, array_keys(self::DEFINISI)))->get()->keyBy('kunci');

        return collect(self::DEFINISI)->reject(fn (array $def) => ! empty($def['sembunyi']))->map(function (array $def, string $kunci) use ($tersimpan) {
            $baris = $tersimpan->get(self::AWAL.$kunci);
            $nilai = $this->memo[$kunci] = $this->baca($def, $baris);
            if (isset($def['token'])) {
                [$def, $nilai] = [$this->sebagaiToken($def), $def['token'] === 'usd' ? Token::dariUsd($nilai) : Token::dariRupiah($nilai)];
            }

            return $def + [
                'kunci' => $kunci,
                'nilai' => $nilai,
                'diubah_periode' => $baris->nilai['periode'] ?? null,
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function baca(array $def, ?Pengaturan $tersimpan): int|bool|float|string
    {
        if ($tersimpan && array_key_exists('v', $tersimpan->nilai ?? [])) {
            return $this->konversi($def, $tersimpan->nilai['v']);
        }

        return $this->konversi($def, $def['config'] ? config($def['config']) : ($def['default'] ?? null));
    }

    public function ubah(Pengguna $admin, string $kunci, mixed $nilaiBaru): void
    {
        if (! $admin->punyaHak(Hak::AdminParameter)) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengubah parameter.');
        }

        $def = $this->definisi($kunci);
        if (! empty($def['sembunyi'])) {
            throw new InvalidArgumentException("Parameter {$kunci} tidak dikenal.");
        }
        if (isset($def['token'])) {
            $token = $this->validasi($this->sebagaiToken($def), $nilaiBaru);
            $nilaiBaru = $def['token'] === 'usd' ? Token::keUsd($token) : Token::keRupiah($token);
        } else {
            $nilaiBaru = $this->validasi($def, $nilaiBaru);
        }
        if ($kunci === 'wilayah_pengambilan') {
            $nilaiBaru = $this->bakukanWilayah($nilaiBaru);
        }

        if ($kunci === 'sentimen_ambang_negatif' && $nilaiBaru >= $this->nilai('sentimen_ambang_positif')) {
            throw new DomainException('Batas negatif harus lebih kecil dari batas positif.');
        }
        if ($kunci === 'sentimen_ambang_positif' && $nilaiBaru <= $this->nilai('sentimen_ambang_negatif')) {
            throw new DomainException('Batas positif harus lebih besar dari batas negatif.');
        }

        if (($kunci === 'tinggi_tayangan' && $nilaiBaru >= $this->nilai('kritis_tayangan')) || ($kunci === 'kritis_tayangan' && $nilaiBaru <= $this->nilai('tinggi_tayangan'))) {
            throw new DomainException('Batas tayangan Tinggi harus lebih kecil dari batas tayangan Kritis.');
        }

        $urutanKomentar = ['ews_sedang', 'ews_tinggi', 'ews_kritis'];
        if (($posisi = array_search($kunci, $urutanKomentar, true)) !== false) {
            if ($posisi > 0 && $nilaiBaru <= $this->nilai($urutanKomentar[$posisi - 1])) {
                throw new DomainException('Nilai harus lebih besar dari '.self::DEFINISI[$urutanKomentar[$posisi - 1]]['label'].'.');
            }
            if ($posisi < 2 && $nilaiBaru >= $this->nilai($urutanKomentar[$posisi + 1])) {
                throw new DomainException('Nilai harus lebih kecil dari '.self::DEFINISI[$urutanKomentar[$posisi + 1]]['label'].'.');
            }
        }

        DB::transaction(function () use ($admin, $kunci, $def, $nilaiBaru) {
            $periode = now('Asia/Jakarta')->format('Y-m');
            $simpan = self::AWAL.$kunci;
            $sebelum = $this->nilai($kunci);

            if (empty($def['bebas']) && (Pengaturan::find($simpan)?->nilai['periode'] ?? null) === $periode) {
                throw new DomainException("Setelan {$def['label']} sudah diubah bulan ini.");
            }

            Pengaturan::updateOrCreate(
                ['kunci' => $simpan],
                ['nilai' => ['v' => $nilaiBaru, 'periode' => $periode], 'diubah_oleh' => $admin->id],
            );
            unset($this->memo[$kunci]);

            $this->audit->catat($admin, 'ubah_parameter', 'pengaturan', null, ['kunci' => $kunci, 'nilai' => $sebelum], ['kunci' => $kunci, 'nilai' => $nilaiBaru]);
        });

        // Batas level berubah: level alert yang sudah ada ikut berubah, sama seperti ambang interaksi.
        if (in_array($kunci, self::KUNCI_HITUNG_ULANG, true)) {
            app(LevelOtomatis::class)->terapkanKeSemuaNanti();
        }
    }

    /**
     * Bobot skor Potensi Viral sebagai pecahan berjumlah 1, urutan config/ews.php. Bawaan dari config sampai diubah di Parameter.
     *
     * @return array<string, float>
     */
    public function bobotSkor(): array
    {
        $dasar = config('ews.skor_ews.bobot');
        $persen = $this->bobotTersimpan ??= (Pengaturan::find(self::KUNCI_BOBOT)?->nilai['v'] ?? false);

        return $persen === false ? $dasar : array_map(fn (string $k) => ((int) ($persen[$k] ?? 0)) / 100, array_combine(array_keys($dasar), array_keys($dasar)));
    }

    /**
     * Bobot dari isian admin: bilangan bulat 0 sampai 100 untuk tiap indikator, berjumlah 100.
     *
     * @return array<string, int>
     */
    public function validasiBobot(mixed $masukan): array
    {
        $persen = [];
        foreach (array_keys(config('ews.skor_ews.bobot')) as $k) {
            $nilai = filter_var(is_array($masukan) ? ($masukan[$k] ?? null) : null, FILTER_VALIDATE_INT);
            if ($nilai === false || $nilai < 0 || $nilai > 100) {
                throw new DomainException('Tiap bobot harus angka bulat 0 sampai 100.');
            }
            $persen[$k] = $nilai;
        }
        if (array_sum($persen) !== 100) {
            throw new DomainException('Jumlah bobot harus 100%, sekarang '.array_sum($persen).'%.');
        }

        return $persen;
    }

    /** Jalankan $fn seolah bobot sudah diganti, tanpa menyimpan (simulasi dampak). */
    public function denganBobot(array $persen, callable $fn): mixed
    {
        $asli = $this->bobotTersimpan;
        $this->bobotTersimpan = $persen;
        try {
            return $fn();
        } finally {
            $this->bobotTersimpan = $asli;
        }
    }

    /** Simpan bobot skor Potensi Viral; level semua alert dihitung ulang di antrean. Bisa diubah kapan saja. */
    public function ubahBobotSkor(Pengguna $admin, mixed $masukan): void
    {
        if (! $admin->punyaHak(Hak::AdminParameter)) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengubah parameter.');
        }
        $persen = $this->validasiBobot($masukan);

        DB::transaction(function () use ($admin, $persen) {
            $sebelum = array_map(fn (float $b) => (int) round($b * 100), $this->bobotSkor());
            Pengaturan::updateOrCreate(['kunci' => self::KUNCI_BOBOT], ['nilai' => ['v' => $persen, 'periode' => now('Asia/Jakarta')->format('Y-m')], 'diubah_oleh' => $admin->id]);
            $this->bobotTersimpan = $persen;
            $this->audit->catat($admin, 'ubah_parameter', 'pengaturan', null, ['kunci' => 'skor_bobot', 'nilai' => $sebelum], ['kunci' => 'skor_bobot', 'nilai' => $persen]);
        });

        app(LevelOtomatis::class)->terapkanKeSemuaNanti();
    }

    /** Kode Polda wilayah pengambilan data, atau null untuk seluruh Indonesia. */
    public function wilayahPengambilan(): ?array
    {
        $kode = self::kodeWilayah((string) $this->nilai('wilayah_pengambilan'));

        return $kode === ['SEMUA'] ? null : $kode;
    }

    /** @return list<string> */
    private static function kodeWilayah(string $teks): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $k) => strtoupper(trim($k)), explode(',', $teks)))));
    }

    /** Huruf besar, tanpa ganda, dan setiap kode harus Polda di Master Data. */
    private function bakukanWilayah(string $teks): string
    {
        $kode = self::kodeWilayah($teks);
        if ($kode === ['SEMUA']) {
            return 'SEMUA';
        }
        $tidakDikenal = array_diff($kode, \App\Models\Satuan::query()->where('jenis', 'polda')->whereIn('kode', $kode)->pluck('kode')->all());
        if ($kode === [] || $tidakDikenal !== []) {
            throw new DomainException('Kode Polda tidak dikenal: '.(implode(', ', $tidakDikenal) ?: '(kosong)').'. Lihat kode di Master Data, atau isi SEMUA.');
        }

        return implode(',', $kode);
    }

    /**
     * @return array<string, mixed>
     */
    private function definisi(string $kunci): array
    {
        return self::DEFINISI[$kunci] ?? throw new InvalidArgumentException("Parameter {$kunci} tidak dikenal.");
    }

    /**
     * Definisi tampilan dalam token bulat; batas rupiah/USD diubah ke token agar nilai tersimpan tetap di dalam batasnya.
     *
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>
     */
    private function sebagaiToken(array $def): array
    {
        $satuToken = $def['token'] === 'usd' ? Token::keUsd(1) : Token::keRupiah(1);

        return ['tipe' => 'int', 'min' => (int) ceil(round($def['min'] / $satuToken, 6)), 'max' => (int) floor(round($def['max'] / $satuToken, 6))] + $def;
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function validasi(array $def, mixed $nilai): int|bool|float|string
    {
        if ($def['tipe'] === 'bool') {
            $hasil = filter_var($nilai, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($hasil === null) {
                throw new DomainException('Nilai harus ya atau tidak.');
            }

            return $hasil;
        }

        if ($def['tipe'] === 'teks') {
            // Isian multibaris: baris baru hasil tempel dijadikan spasi supaya nilainya tetap satu baris.
            $teks = trim(preg_replace('/\s*[\r\n]+\s*/', ' ', (string) $nilai));
            if ($teks === '' || mb_strlen($teks) > $def['max']) {
                throw new DomainException("{$def['label']} harus diisi, paling banyak {$def['max']} karakter.");
            }

            return $teks;
        }

        if ($def['tipe'] === 'desimal') {
            $angka = filter_var(str_replace(',', '.', (string) $nilai), FILTER_VALIDATE_FLOAT);
            if ($angka === false) {
                throw new DomainException("{$def['label']} harus berupa angka.");
            }
        } elseif (filter_var($nilai, FILTER_VALIDATE_INT) === false) {
            throw new DomainException("{$def['label']} harus berupa angka bulat, tanpa koma.");
        } else {
            $angka = (int) $nilai;
        }

        if ($angka < $def['min'] || $angka > $def['max']) {
            throw new DomainException("{$def['label']} harus antara {$def['min']} dan {$def['max']} {$def['satuan']}.");
        }

        return $angka;
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function konversi(array $def, mixed $nilai): int|bool|float|string
    {
        return match ($def['tipe']) {
            'teks' => (string) $nilai,
            'bool' => (bool) $nilai,
            'desimal' => (float) $nilai,
            default => (int) $nilai,
        };
    }

    /** Setelan berbentuk tabel yang disimpan utuh (4 Des 2026): bobot urutan, tabel poin, aturan hasil penanganan. */
    public const JENIS_ATURAN = ['urutan', 'poin', 'hasil'];

    private const AWAL_ATURAN = 'param.aturan_';

    /** Pilihan tiap aturan hasil penanganan; yang pertama adalah bawaan (keputusan klien). */
    public const PILIHAN_HASIL = [
        'gagal_dari_bawah' => ['tinggi', 'kritis'],
        'berhasil_kritis' => ['rendah', 'sedang', 'tinggi'],
        'berhasil_tinggi' => ['rendah', 'sedang'],
    ];

    /** @var array<string, array<string, mixed>|false> baris tersimpan per jenis; false = belum pernah diubah */
    private array $barisAturan = [];

    /** @var array<string, array<string, mixed>> nilai pengganti sementara untuk menghitung dampak */
    private array $aturanSementara = [];

    private ?\Carbon\CarbonInterface $waktuAturan = null;

    /** @return array<string, mixed> */
    public function aturanBawaan(string $jenis): array
    {
        return match ($jenis) {
            'urutan' => array_map(fn (array $k) => (int) round($k[1] * 100), \App\Services\Keputusan\Saw::KRITERIA),
            'poin' => [
                'respons' => array_map(fn (array $b) => ['menit' => intdiv($b['kurang_dari_detik'], 60), 'poin' => (int) $b['poin']], config('ews.poin_respons')),
                'respons_lewat' => (int) config('ews.poin_di_atas_tiga_jam'),
                'selesai' => array_map(fn (array $b) => ['menit' => (int) $b['maks_menit'], 'poin' => (int) $b['poin']], config('ews.poin_penyelesaian')),
                'selesai_lewat' => (int) config('ews.poin_penyelesaian_lewat'),
            ],
            'hasil' => array_map(fn (array $pilihan) => $pilihan[0], self::PILIHAN_HASIL),
            default => throw new InvalidArgumentException("Aturan tidak dikenal: {$jenis}"),
        };
    }

    /** @return array<string, mixed> yang berlaku: tersimpan, atau bawaan bila belum pernah diubah */
    public function aturan(string $jenis, ?\Carbon\CarbonInterface $pada = null): array
    {
        if (isset($this->aturanSementara[$jenis])) {
            return $this->aturanSementara[$jenis];
        }
        $baris = $this->barisAturan($jenis);
        if ($baris === false) {
            return $this->aturanBawaan($jenis);
        }
        // Perubahan hanya berlaku ke depan: periode atau tiket sebelum perubahan memakai aturan yang berlaku saat itu.
        $pada ??= $this->waktuAturan;
        if ($pada === null || $pada->gte(now())) {
            return $baris['v'];
        }
        $nilai = $this->aturanBawaan($jenis);
        foreach ($baris['riwayat'] ?? [] as $r) {
            if (\Carbon\CarbonImmutable::parse($r['sejak'])->lte($pada)) {
                $nilai = $r['v'];
            }
        }

        return $nilai;
    }

    /** Tetapkan waktu acuan aturan untuk sisa permintaan ini, misalnya akhir periode yang sedang ditampilkan. */
    public function aturanPada(?\Carbon\CarbonInterface $pada): void
    {
        $this->waktuAturan = $pada;
    }

    /** Jalankan $fn dengan aturan yang berlaku pada waktu itu. */
    public function padaWaktu(\Carbon\CarbonInterface $pada, callable $fn): mixed
    {
        $asli = $this->waktuAturan;
        $this->waktuAturan = $pada;
        try {
            return $fn();
        } finally {
            $this->waktuAturan = $asli;
        }
    }

    private function barisAturan(string $jenis): array|false
    {
        return $this->barisAturan[$jenis] ??= (Pengaturan::find(self::AWAL_ATURAN.$jenis)?->nilai ?? false);
    }

    /** Kriteria urutan "yang perlu didahulukan" dengan bobot yang berlaku, bentuknya sama dengan Saw::KRITERIA. */
    public function bobotUrutan(): array
    {
        $persen = $this->aturan('urutan');
        $kriteria = \App\Services\Keputusan\Saw::KRITERIA;
        foreach ($kriteria as $kunci => &$k) {
            $k[1] = ((int) ($persen[$kunci] ?? 0)) / 100;
        }

        return $kriteria;
    }

    /** Tabel poin yang berlaku, dalam bentuk kunci config('ews.<kunci>') yang lama; label dibuat dari batasnya. */
    public function poin(string $kunci): array|int
    {
        $a = $this->aturan('poin');
        $r = $a['respons'];
        $akhir = count($r) - 1;

        return match ($kunci) {
            // Baris terakhir memuat tepat batasnya (180 menit masih dapat poin), seperti aturan awal.
            'poin_respons' => array_map(fn (array $b, int $i) => [
                'kurang_dari_detik' => $b['menit'] * 60 + ($i === $akhir ? 1 : 0), 'poin' => $b['poin'],
                'label' => $i === 0 ? "Kurang dari {$b['menit']} menit" : $r[$i - 1]['menit'].' sampai '.($i === $akhir ? '' : 'di bawah ').$b['menit'].' menit',
            ], $r, array_keys($r)),
            'poin_di_atas_tiga_jam' => (int) $a['respons_lewat'],
            'poin_penyelesaian' => array_map(fn (array $b) => ['maks_menit' => $b['menit'], 'poin' => $b['poin']], $a['selesai']),
            'poin_penyelesaian_lewat' => (int) $a['selesai_lewat'],
            default => throw new InvalidArgumentException("Tabel poin tidak dikenal: {$kunci}"),
        };
    }

    /** Versi kebijakan yang dicatat di buku poin: berganti tiap tabel poin diubah lewat menu. */
    public function versiPoin(): string
    {
        return $this->barisAturan('poin')['versi'] ?? config('ews.kpi_versi');
    }

    /** @return array<string, mixed> nilai yang sudah rapi; melempar DomainException bila tidak sah */
    public function validasiAturan(string $jenis, mixed $masukan): array
    {
        $masukan = is_array($masukan) ? $masukan : [];
        $bulat = fn (mixed $n, int $min, int $maks, string $pesan): int => ($v = filter_var($n, FILTER_VALIDATE_INT)) === false || $v < $min || $v > $maks
            ? throw new DomainException($pesan) : $v;
        $bawaan = $this->aturanBawaan($jenis);

        if ($jenis === 'urutan') {
            $persen = [];
            foreach (array_keys($bawaan) as $k) {
                $persen[$k] = $bulat($masukan[$k] ?? null, 0, 100, 'Tiap bobot harus angka bulat 0 sampai 100.');
            }
            if (array_sum($persen) !== 100) {
                throw new DomainException('Jumlah bobot harus 100%, sekarang '.array_sum($persen).'%.');
            }

            return $persen;
        }
        if ($jenis === 'hasil') {
            $hasil = [];
            foreach (self::PILIHAN_HASIL as $k => $pilihan) {
                if (! in_array($masukan[$k] ?? null, $pilihan, true)) {
                    throw new DomainException('Pilihan aturan hasil penanganan tidak dikenal.');
                }
                $hasil[$k] = $masukan[$k];
            }

            return $hasil;
        }

        $rapi = [];
        foreach (['respons', 'selesai'] as $bagian) {
            $sebelum = null;
            foreach (array_keys($bawaan[$bagian]) as $i) {
                $baris = [
                    'menit' => $bulat($masukan[$bagian][$i]['menit'] ?? null, 1, 43200, 'Batas waktu harus angka bulat 1 sampai 43.200 menit.'),
                    'poin' => $bulat($masukan[$bagian][$i]['poin'] ?? null, -100, 100, 'Poin harus angka bulat -100 sampai 100.'),
                ];
                if ($sebelum !== null && $baris['menit'] <= $sebelum['menit']) {
                    throw new DomainException('Batas waktu tiap baris harus lebih lama dari baris di atasnya.');
                }
                if ($sebelum !== null && $baris['poin'] > $sebelum['poin']) {
                    throw new DomainException('Poin untuk waktu yang lebih lama tidak boleh lebih besar dari baris di atasnya.');
                }
                $rapi[$bagian][] = $sebelum = $baris;
            }
            $rapi[$bagian.'_lewat'] = $bulat($masukan[$bagian.'_lewat'] ?? null, -100, 100, 'Poin harus angka bulat -100 sampai 100.');
            if ($rapi[$bagian.'_lewat'] > $sebelum['poin']) {
                throw new DomainException('Poin setelah lewat batas tidak boleh lebih besar dari baris terakhir.');
            }
        }

        return $rapi;
    }

    /** Jalankan $fn seolah aturan ini sudah berlaku, tanpa menyimpan; untuk menghitung dampak sebelum disimpan. */
    public function denganAturan(string $jenis, array $nilai, callable $fn): mixed
    {
        $this->aturanSementara[$jenis] = $nilai;
        try {
            return $fn();
        } finally {
            unset($this->aturanSementara[$jenis]);
        }
    }

    public function ubahAturan(Pengguna $admin, string $jenis, mixed $masukan): void
    {
        if (! $admin->punyaHak(Hak::AdminParameter)) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengubah parameter.');
        }
        $nilai = $this->validasiAturan($jenis, $masukan);

        DB::transaction(function () use ($admin, $jenis, $nilai) {
            $sebelum = $this->barisAturan($jenis)['v'] ?? $this->aturanBawaan($jenis);
            $riwayat = [...($this->barisAturan($jenis)['riwayat'] ?? []), ['sejak' => now()->toIso8601String(), 'v' => $nilai]];
            $baris = ['v' => $nilai, 'periode' => now('Asia/Jakarta')->format('Y-m'), 'riwayat' => $riwayat] + ($jenis === 'poin' ? ['versi' => 'menu-'.now()->format('Y-m-d-His')] : []);
            Pengaturan::updateOrCreate(['kunci' => self::AWAL_ATURAN.$jenis], ['nilai' => $baris, 'diubah_oleh' => $admin->id]);
            $this->barisAturan[$jenis] = $baris;
            $this->audit->catat($admin, 'ubah_parameter', 'pengaturan', null, ['kunci' => 'aturan_'.$jenis, 'nilai' => $sebelum], ['kunci' => 'aturan_'.$jenis, 'nilai' => $nilai]);
        });
    }
}
