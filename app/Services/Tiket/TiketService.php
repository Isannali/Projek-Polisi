<?php

namespace App\Services\Tiket;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use App\Models\Aduan;
use App\Models\HasilCek;
use App\Models\Isu;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\Tiket;
use App\Models\TiketBukti;
use App\Models\TiketDisposisi;
use App\Models\TiketKomentar;
use App\Models\TiketStatusLog;
use App\Services\Audit\AuditLogger;
use App\Services\Laporan\LaporanAduan;
use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use DomainException;

/**
 * Aturan kerja tiket (PRD bagian 5, 6, 9, dan R1–R10). Setiap perubahan ditulis ke log dan
 * audit dalam transaksi yang sama.
 */
class TiketService
{
    /** Aturan validasi berkas bukti, sama untuk API dan web: foto, video, atau dokumen PDF sampai 4 MB (batas badan permintaan Vercel 4,5 MB). */
    private const STATUS_BISA_DIAJUKAN = [StatusTiket::DalamPenanganan, StatusTiket::KonfirmasiLapangan, StatusTiket::Dikembalikan];

    public const HASIL_CEK_BELUM = 'Hasil cek belum dicatat. Penerima link penanganan atau Polda mencatat Benar atau Hoaks dulu.';

    // Video bukti tidak diterima (keputusan 2 Desember 2026); bukti video lama tetap bisa diputar.
    public const ATURAN_BERKAS = ['file', 'max:4096', 'mimetypes:image/jpeg,image/png,application/pdf'];

    /** Command Center hanya mengirim ke Polda; Polda yang meneruskan ke Polres dan Polsek. */
    public const JENIS_TUJUAN = ['polda'];

    /** Status saat batas waktu penanganan dijeda: diajukan (menunggu validasi) dan sudah divalidasi. */
    private const STATUS_JEDA = [StatusTiket::MenungguValidasi, StatusTiket::Tertangani];

    public const JENIS_POLRES = ['polres', 'polresta', 'polrestabes'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PoinRespons $poin,
    ) {}

    /**
     * Command Center membuat tiket dari early warning (PRD bagian 6, R3).
     *
     * @param  array{isu_id?: ?int, satuan_tujuan_id: int, ringkasan: string, tingkat_urgensi: string, wilayah_teks?: ?string, rekomendasi_awal?: ?string}  $data
     */
    public function buat(Pengguna $aktor, array $data, bool $dariAduan = false): Tiket
    {
        $hakBuat = $dariAduan ? Hak::AduanDistribusi : Hak::TiketBuat;
        if (! $aktor->punyaHak($hakBuat)) {
            throw new AuthorizationException('Peran Anda tidak punya hak membuat tiket.');
        }

        if (! empty($data['isu_id'])) {
            $isu = Isu::findOrFail($data['isu_id']);

            if (! $isu->negatif()) {
                throw new DomainException('Sentimen positif dan netral cukup diketahui, tidak bisa dijadikan tiket.');
            }

            if ($isu->status_verifikasi !== StatusVerifikasi::Dikirim) {
                throw new DomainException('Tiket hanya dapat dibuat dari data yang sudah dikirim sebagai peringatan dini.');
            }
        }

        $tiket = DB::transaction(function () use ($aktor, $data, $dariAduan, $hakBuat) {
            // Kunci isu supaya dua permintaan bersamaan tidak sama-sama lolos cek "belum ada tiket".
            if (! empty($data['isu_id'])) {
                $isuTerkunci = Isu::query()->lockForUpdate()->findOrFail($data['isu_id']);

                if (! $isuTerkunci->negatif()) {
                    throw new DomainException('Sentimen positif dan netral cukup diketahui, tidak bisa dijadikan tiket.');
                }

                if ($isuTerkunci->status_verifikasi !== StatusVerifikasi::Dikirim) {
                    throw new DomainException('Tiket hanya dapat dibuat dari data yang sudah dikirim sebagai peringatan dini.');
                }

                if (Tiket::where('isu_id', $isuTerkunci->id)->exists()) {
                    throw new DomainException('Data ini sudah memiliki tiket.');
                }
            }

            $satuan = Satuan::query()->lockForUpdate()->findOrFail($data['satuan_tujuan_id']);

            // Polda (Supervisor bercakupan Polda) boleh memilih dirinya atau Polres di bawahnya, seperti disposisi aduan.
            $dariPolda = fn ($item) => $item->peran === PeranKode::Supervisor && $item->cakupan->jenis === 'polda';
            $dariMabes = $aktor->perananAktif()->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin
                || ($item->peran === PeranKode::CommandCenter && $item->cakupan->jenis === 'mabes'));
            $jenis = $dariAduan || $aktor->perananAktif()->contains($dariPolda) ? [...self::JENIS_TUJUAN, ...self::JENIS_POLRES] : self::JENIS_TUJUAN;
            // Super Admin dan Command Center Mabes boleh menugaskan tiket kepada Mabes sendiri (opsi ini juga tampil di form).
            $jenis = $dariMabes ? [...$jenis, 'mabes'] : $jenis;
            if (! $satuan->aktif || ! in_array($satuan->jenis, $jenis, true)) {
                throw new DomainException($jenis === self::JENIS_TUJUAN ? 'Tujuan tiket harus berupa Polda yang aktif.' : 'Tujuan tiket harus berupa Polda atau Polres yang aktif.');
            }

            if (! $aktor->perananAktif()->contains(fn ($item) => in_array($hakBuat->value, $item->hak, true)
                && ($item->peran === PeranKode::SuperAdmin
                    || (($dariAduan || $item->peran === PeranKode::CommandCenter || $dariPolda($item)) && str_starts_with($satuan->path, $item->cakupan->path))))) {
                throw new AuthorizationException('Tujuan tiket berada di luar wilayah pengiriman Anda.');
            }

            $tahun = now('Asia/Jakarta')->year;
            $awalan = sprintf('EWS-%s-%d-', $satuan->kode, $tahun);
            $terakhir = Tiket::query()
                // Awalan dengan like (bukan substr) supaya indeks unik nomor bisa dipakai; % dan _ di kode satuan di-escape.
                ->whereRaw("nomor like ? escape '!'", [str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $awalan).'%'])
                ->orderByDesc('nomor')
                ->value('nomor');
            $urut = $terakhir ? (int) substr($terakhir, strlen($awalan)) + 1 : 1;

            $tiket = Tiket::create([
                'nomor' => sprintf('EWS-%s-%d-%05d', $satuan->kode, $tahun, $urut),
                'isu_id' => $data['isu_id'] ?? null,
                'satuan_tujuan_id' => $satuan->id,
                'fungsi' => $this->fungsiAwal($data),
                'status' => StatusTiket::Baru,
                'tingkat_urgensi' => $data['tingkat_urgensi'],
                'ringkasan' => $data['ringkasan'],
                'wilayah_teks' => $data['wilayah_teks'] ?? null,
                'rekomendasi_awal' => $data['rekomendasi_awal'] ?? null,
                'dibuat_oleh' => $aktor->id,
            ]);

            TiketStatusLog::create([
                'tiket_id' => $tiket->id,
                'dari' => null,
                'ke' => StatusTiket::Baru,
                'oleh_pengguna_id' => $aktor->id,
                'waktu' => now(),
            ]);

            $this->audit->catat($aktor, 'tiket.buat', 'tiket', $tiket->id, null, ['nomor' => $tiket->nomor]);

            return $tiket;
        });

        // Setelah respons terkirim dan transaksi (juga milik pemanggil) selesai; thumbnail CDN cepat kedaluwarsa.
        \Illuminate\Support\defer(function () use ($tiket) {
            $baru = $tiket->fresh(); // null bila transaksi pemanggil dibatalkan
            $baru && $this->simpanGambarSumber($baru);
        });

        return $tiket;
    }

    /** Simpan thumbnail postingan sumber sebagai capture tiket bila belum ada capture; galat tidak menggagalkan tiket. */
    public function simpanGambarSumber(Tiket $tiket): void
    {
        $path = null;
        try {
            if ($tiket->capture_path) {
                return;
            }
            $sumber = $tiket->isu?->sumber ?? collect();
            $url = ($sumber->sortByDesc('engagement')->first()?->gambar_url)
                ?? $sumber->whereNotNull('gambar_url')->sortByDesc('impresi')->first()?->gambar_url;
            if (! LaporanAduan::gambarAman($url)) {
                return;
            }
            $r = Http::timeout(8)->connectTimeout(4)->get($url);
            $isi = $r->successful() ? $r->body() : '';
            $mime = $isi !== '' && strlen($isi) <= 8_000_000 ? (@getimagesizefromstring($isi)['mime'] ?? null) : null;
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
            if (! $ext) {
                return;
            }
            $disk = config('filesystems.default');
            $path = 'capture/'.$tiket->id.'/'.Str::random(40).'.'.$ext;
            Storage::disk($disk)->put($path, $isi);
            if (Tiket::whereKey($tiket->id)->whereNull('capture_path')->update(['capture_path' => $path]) === 0) {
                Storage::disk($disk)->delete($path);
            }
        } catch (Throwable $e) {
            Log::warning('Gambar sumber tiket gagal disimpan: '.$e->getMessage(), ['tiket_id' => $tiket->id]);
            $path && rescue(fn () => Storage::disk(config('filesystems.default'))->delete($path), report: false);
        }
    }

    /**
     * Aturan isian bukti untuk web dan link. Penyelesaian wajib jenis tindakan dan tangkapan layar; tautan opsional.
     *
     * @return array<string, list<mixed>>
     */
    public static function aturanBukti(bool $wajibTahap = false, bool $banyak = false): array
    {
        return [
            'tahap' => [$wajibTahap ? 'required' : 'sometimes', Rule::in(['respons', 'penyelesaian'])],
            ...($banyak
                ? [
                    'berkas' => ['required_without:tautan', 'required_if:tahap,penyelesaian', 'array', 'max:'.(int) config('ews.maks_berkas_unggah')],
                    'berkas.*' => self::ATURAN_BERKAS,
                ]
                : ['berkas' => ['required_without:tautan', 'required_if:tahap,penyelesaian', ...self::ATURAN_BERKAS]]),
            'tautan' => ['required_without:berkas', 'nullable', 'url:http,https', 'max:2048'],
            'tindakan' => ['required_if:tahap,penyelesaian', 'nullable', Rule::in(array_keys(config('ews.jenis_tindakan')))],
            'komentar' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Command Center memeriksa, membuat, dan mengirim tiket dalam satu aksi. Sentimen dan wilayah dinilai
     * otomatis; klik pengiriman dicatat sebagai verifikasi manusia untuk alert semua level. Alert yang sudah
     * ditandai tidak relevan tetap ditolak. Tidak ada pengiriman tanpa klik.
     *
     * @param  array{isu_id: int, satuan_tujuan_id: int, ringkasan: string, tingkat_urgensi: string}  $data
     */
    public function buatDanKirim(Pengguna $aktor, array $data): Tiket
    {
        if (! $aktor->punyaHak(Hak::TiketBuat)) {
            throw new AuthorizationException('Peran Anda tidak punya hak membuat tiket.');
        }

        return DB::transaction(function () use ($aktor, $data) {
            $isu = Isu::query()->lockForUpdate()->findOrFail($data['isu_id']);

            if (! $isu->negatif()) {
                throw new DomainException('Sentimen positif dan netral cukup diketahui, tidak bisa dijadikan tiket.');
            }

            $teruskan = $isu->status_verifikasi === StatusVerifikasi::Menunggu;
            if ($teruskan) {
                $isu->alasanPerubahan = 'Dibuatkan tiket';
                $isu->olehPerubahan = $aktor->id;
                $isu->update(['status_verifikasi' => StatusVerifikasi::Dikirim, 'diverifikasi_oleh' => $aktor->id, 'diverifikasi_pada' => now()]);
                $this->audit->catat($aktor, 'isu.early_warning', 'isu', $isu->id,
                    ['status_verifikasi' => StatusVerifikasi::Menunggu->value], ['status_verifikasi' => StatusVerifikasi::Dikirim->value]);
            }

            $tiket = $this->buat($aktor, $data);
            // Nomor tiket baru ada setelah dibuat, sedangkan status isu harus sudah Dikirim sebelumnya.
            if ($teruskan) {
                $isu->riwayatStatus()->latest('id')->first()?->update(['alasan' => "Dibuatkan tiket {$tiket->nomor}"]);
            }

            return $this->ubahStatus($tiket, $aktor, StatusTiket::Terkirim);
        });
    }

    /**
     * Ubah status tiket. Transisi dan peran diizinkan di StatusTiket::transisi().
     */
    /** Menutup tiket karena penolakan (Ditolak atau Duplikat) hanya oleh Mabes dan Super Admin; Polda dan Polres mengembalikannya ke Mabes. */
    public function bolehTutupKarenaPenolakan(Pengguna $aktor): bool
    {
        return ! $aktor->hanyaLihat() && $aktor->perananAktif()->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin || $item->cakupan->jenis === 'mabes');
    }

    public function ubahStatus(Tiket $tiket, Pengguna $aktor, StatusTiket $ke, ?string $catatan = null, ?int $indukId = null): Tiket
    {
        DB::transaction(function () use ($tiket, $aktor, $ke, $catatan, $indukId) {
            // Semua cek memakai baris yang terkunci, bukan salinan di memori yang bisa sudah usang.
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            $dari = $terkini->status;

            if (! $dari->bolehKe($ke)) {
                throw new DomainException("Status tidak dapat diubah dari {$dari->label()} ke {$ke->label()}.");
            }

            if (in_array($ke, [StatusTiket::Ditolak, StatusTiket::Duplikat], true) && ! $this->bolehTutupKarenaPenolakan($aktor)) {
                throw new AuthorizationException('Hanya Mabes yang dapat menutup tiket sebagai ditolak atau duplikat. Polda: kembalikan tiket ke Mabes dengan alasannya.');
            }

            $hak = $dari->hakUntuk($ke);
            if ($ke === StatusTiket::Terkirim && Aduan::query()->where('tiket_id', $terkini->id)->exists()) {
                $hak = Hak::AduanDistribusi;
            }
            // Disposisi aduan: pemegang hak yang membawahi satuan tujuan boleh mengirim (Operator Polda ke Polres-nya).
            $disposisiAduan = $hak === Hak::AduanDistribusi && $aktor->perananAktif()->contains(
                fn ($item) => in_array($hak->value, $item->hak, true)
                    && str_starts_with($terkini->satuanTujuan()->value('path'), $item->cakupan->path));
            if (! $disposisiAduan && ! $this->boleh($aktor, $terkini, $hak)) {
                throw new AuthorizationException('Peran Anda tidak boleh mengubah status ini.');
            }

            if (in_array($ke, [StatusTiket::Dikembalikan, StatusTiket::DalamPenanganan], true) && $dari === StatusTiket::Tertangani) {
                $this->wajibCatatan($catatan, 'Membuka kembali tiket yang sudah tertangani wajib memakai alasan tertulis.');
            }

            if ($ke === StatusTiket::Dikembalikan) {
                $this->wajibCatatan($catatan, 'Pengembalian tiket wajib memakai alasan.');

                // Pelaksana tidak boleh "mengembalikan" pengajuannya sendiri.
                if ($dari === StatusTiket::MenungguValidasi) {
                    $this->pastikanValidatorBukanPelaksana($terkini, $aktor);
                }
            }

            // Tiket yang diteruskan lewat link baru boleh diajukan setelah penerimanya mencatat hasil cek final.
            if ($ke === StatusTiket::MenungguValidasi) {
                $this->pastikanBuktiPenyelesaian($terkini, $terkini->penerimaWajib()->exists());
            }

            // Hasil cek bukan Benar/Hoaks tidak bisa divalidasi; validator menutupnya sebagai Ditolak.
            if ($ke === StatusTiket::Ditolak && in_array($dari, [StatusTiket::MenungguValidasi, StatusTiket::Dikembalikan], true)) {
                $this->pastikanValidatorBukanPelaksana($terkini, $aktor);
            }

            if (in_array($ke, [StatusTiket::ButuhInfo, StatusTiket::Ditolak, StatusTiket::Duplikat], true)) {
                $this->wajibCatatan($catatan, 'Alasan wajib diisi untuk status ini.');
            }

            if ($ke === StatusTiket::Duplikat) {
                $induk = $indukId ? Tiket::query()->find($indukId) : null;

                if (! $induk || $induk->id === $terkini->id) {
                    throw new DomainException('Tiket duplikat harus menunjuk tiket induk yang lain.');
                }

                if (in_array($induk->status, [StatusTiket::Ditolak, StatusTiket::Duplikat], true)) {
                    throw new DomainException('Tiket induk tidak boleh berstatus Ditolak atau Duplikat.');
                }

                $terkini->tiket_induk_id = $induk->id;
            }

            if ($ke === StatusTiket::Tertangani) {
                $this->pastikanValidatorBukanPelaksana($terkini, $aktor);

                if (! in_array($terkini->hasilCekTerakhir?->hasil, HasilCek::HASIL_FINAL, true)) {
                    throw new DomainException('Tiket hanya bisa ditutup setelah hasil cek resmi Benar, Hoaks, atau Di luar kewenangan tercatat.');
                }

                $this->pastikanBuktiPenyelesaian($terkini);
            }

            $sebelum = ['status' => $dari->value];

            $terkini->status = $ke;

            // batas penanganan baru berjalan saat tiket dikirim, bukan saat draft dibuat.
            if ($dari === StatusTiket::Baru && $ke === StatusTiket::Terkirim) {
                $terkini->sla_batas_at = now()->addHours((int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('sla_jam'));
                $terkini->sla_sisa_detik = null;
            }

            // Jeda batas: berhenti saat diajukan, lanjut dari sisanya bila dibuka lagi. Tertangani dan Ditolak mempertahankan jeda.
            $jedaDari = in_array($dari, self::STATUS_JEDA, true);
            $jedaKe = in_array($ke, self::STATUS_JEDA, true);
            if ($jedaKe && ! $jedaDari && $terkini->sla_batas_at !== null) {
                $terkini->sla_sisa_detik = (int) now()->diffInSeconds($terkini->sla_batas_at, false);
                $terkini->sla_batas_at = null;
                $terkini->sla_peringatan_pada = null;
            } elseif ($jedaDari && in_array($ke, [StatusTiket::Dikembalikan, StatusTiket::DalamPenanganan], true) && $terkini->sla_sisa_detik !== null) {
                $terkini->sla_batas_at = now()->addSeconds($terkini->sla_sisa_detik);
                $terkini->sla_sisa_detik = null;
                $terkini->sla_peringatan_pada = null;
            }

            if ($ke === StatusTiket::Tertangani) {
                $terkini->ditutup_pada = now();
                $terkini->ditutup_oleh = $aktor->id;
                $terkini->poin_respons = $this->poin->hitung($terkini);
                $terkini->poin_penyelesaian = $this->poin->penyelesaianSaatTutup($terkini);
                $this->poin->catat($terkini, $aktor);
            }

            // Ditolak dan Duplikat menutup tiket tanpa poin KPI dan tanpa batas penanganan.
            if (in_array($ke, [StatusTiket::Ditolak, StatusTiket::Duplikat], true)) {
                $terkini->ditutup_pada = now();
                $terkini->ditutup_oleh = $aktor->id;
            }

            if ($dari === StatusTiket::Tertangani) {
                $this->poin->balikkan($terkini, $aktor);
                $terkini->ditutup_pada = null;
                $terkini->ditutup_oleh = null;
                $terkini->poin_respons = null;
                $terkini->poin_penyelesaian = null;
            }

            $terkini->save();

            TiketStatusLog::create([
                'tiket_id' => $terkini->id,
                'dari' => $dari,
                'ke' => $ke,
                'oleh_pengguna_id' => $aktor->id,
                'catatan' => $catatan,
                'waktu' => now(),
            ]);

            $this->audit->catat($aktor, 'tiket.status', 'tiket', $terkini->id, $sebelum, ['status' => $ke->value]);

            // Pelaku yang sudah menyelesaikan bagiannya tidak perlu lagi melihat notifikasi tiket ini sebagai belum dibaca.
            if ($ke === StatusTiket::MenungguValidasi || $ke->selesai()) {
                // Disaring di PHP: kolom notifications.data bertipe text, dan Postgres menolak operator JSON pada text.
                $aktor->unreadNotifications()->get()->where('data.tiket_id', $terkini->id)->each->markAsRead();
            }

            if ($ke === StatusTiket::Terkirim) {
                $notifikasi = app(NotifikasiService::class);
                $penerima = $notifikasi->penerimaTiket($terkini, [PeranKode::Supervisor, PeranKode::PiketSpkt])
                    ->merge($notifikasi->penerimaOperatorPolda($terkini))->unique('id');
                $notifikasi->kirim($penerima, 'Tiket baru', "Tiket {$terkini->nomor} dikirim ke satuan Anda.", $terkini);
            }

            $this->beritahuLangkahBerikutnya($terkini, $aktor, $ke, $catatan);
        });

        return $tiket->refresh();
    }

    private function cabutDisposisi(Tiket $tiket): void
    {
        $tiket->disposisi()->reorder()->whereNull('dicabut_pada')->update(['dicabut_pada' => now()]);
    }

    /** Beri tahu pihak yang harus bertindak berikutnya saat tiket diajukan, ditutup, atau dikembalikan. */
    private function beritahuLangkahBerikutnya(Tiket $tiket, Pengguna $aktor, StatusTiket $ke, ?string $catatan): void
    {
        $notifikasi = app(NotifikasiService::class);

        if ($ke === StatusTiket::MenungguValidasi) {
            $penerima = $notifikasi->penerimaTiket($tiket, [PeranKode::CommandCenter, PeranKode::Supervisor, PeranKode::Validator])
                ->reject(fn (Pengguna $p) => $p->id === $aktor->id || $p->id === $tiket->pic_pengguna_id);
            $notifikasi->kirim($penerima, 'Tiket menunggu validasi', "Tiket {$tiket->nomor} diajukan untuk validasi. Periksa bukti lalu tutup atau kembalikan.", $tiket);

            return;
        }

        $pesan = match ($ke) {
            StatusTiket::Tertangani => "Tiket {$tiket->nomor} sudah divalidasi dan ditutup.",
            StatusTiket::Dikembalikan => "Tiket {$tiket->nomor} dikembalikan. Alasan: {$catatan}. Lengkapi lalu ajukan validasi lagi.",
            StatusTiket::ButuhInfo => "Tiket {$tiket->nomor} membutuhkan informasi tambahan: {$catatan}.",
            StatusTiket::Ditolak => "Tiket {$tiket->nomor} ditolak. Alasan: {$catatan}.",
            StatusTiket::Duplikat => "Tiket {$tiket->nomor} ditandai duplikat dari {$tiket->induk?->nomor}. Alasan: {$catatan}.",
            default => null,
        };

        if ($pesan === null) {
            return;
        }

        // PIC dan semua pengguna satuan tujuan: alur lewat link tidak punya PIC.
        $penerima = $notifikasi->penerimaSatuanTujuan($tiket)
            ->merge(Pengguna::query()->whereKey($tiket->pic_pengguna_id)->where('aktif', true)->get())
            ->unique('id')->reject(fn (Pengguna $p) => $p->id === $aktor->id)->values();
        $notifikasi->kirim($penerima, match ($ke) {
            StatusTiket::Tertangani => 'Tiket ditutup',
            StatusTiket::ButuhInfo => 'Tiket butuh informasi',
            StatusTiket::Ditolak => 'Tiket ditolak',
            StatusTiket::Duplikat => 'Tiket duplikat',
            default => 'Tiket dikembalikan',
        }, $pesan, $tiket);
    }

    /**
     * Polda meneruskan tiketnya ke Polres di bawahnya; Polres yang menjalankan penanganan. Hanya sebelum Polda memulai.
     * Tiket tetap Terkirim untuk Polres, jam dan batas penanganan Polres mulai dari sini, dan Polda tetap bisa
     * memvalidasi (hakUntuk) bersama Mabes.
     */
    public function teruskanKePolres(Tiket $tiket, Pengguna $aktor, Satuan $polres, ?string $catatan = null): Tiket
    {
        DB::transaction(function () use ($tiket, $aktor, $polres, $catatan) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            if (! $this->boleh($aktor, $terkini, Hak::TiketTeruskanPolres)) {
                throw new AuthorizationException('Peran Anda tidak boleh meneruskan tiket ke Polres.');
            }

            $polda = $terkini->satuanTujuan()->firstOrFail();

            if ($polda->jenis !== 'polda') {
                throw new DomainException('Hanya tiket yang sedang di Polda yang dapat diteruskan ke Polres.');
            }
            if (! $polres->aktif || ! in_array($polres->jenis, self::JENIS_POLRES, true) || ! str_starts_with($polres->path, $polda->path)) {
                throw new DomainException('Pilih Polres aktif di bawah '.$polda->nama.'.');
            }
            if ($terkini->status !== StatusTiket::Terkirim || $terkini->minta_alih_pada !== null) {
                throw new DomainException('Tiket hanya dapat diteruskan ke Polres sebelum Polda memulai penanganan.');
            }

            // Jam Polda berhenti di sini; Polres mulai dengan batas penanganan penuh.
            $this->poin->catatSebelumAlih($terkini, $aktor);
            $terkini->update([
                'satuan_tujuan_id' => $polres->id,
                'teruskan_dari_satuan_id' => $polda->id,
                'pic_pengguna_id' => null,
                'dialihkan_pada' => now(),
                'sla_batas_at' => now()->addHours((int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('sla_jam')),
                'sla_sisa_detik' => null,
                'sla_peringatan_pada' => null,
            ]);
            $this->cabutDisposisi($terkini);

            TiketStatusLog::create([
                'tiket_id' => $terkini->id, 'dari' => $terkini->status, 'ke' => $terkini->status, 'oleh_pengguna_id' => $aktor->id,
                'catatan' => trim('Diteruskan dari '.$polda->nama.' ke '.$polres->nama.'. '.($catatan ?? '')),
                'waktu' => now(),
            ]);
            $this->audit->catat($aktor, 'tiket.teruskan_polres', 'tiket', $terkini->id, ['satuan_tujuan_id' => $polda->id], ['satuan_tujuan_id' => $polres->id]);

            $notifikasi = app(NotifikasiService::class);
            $notifikasi->kirim($notifikasi->penerimaTiket($terkini, [PeranKode::Supervisor, PeranKode::PiketSpkt]),
                'Tiket diteruskan ke Polres Anda', "{$polda->nama} meneruskan tiket {$terkini->nomor} untuk Anda tangani.", $terkini);
        });

        return $tiket->refresh();
    }

    /** Polres tujuan boleh menolak tiket yang bukan wilayahnya; tiket kembali ke Polda pengirim. */
    public function bolehKembalikanKePolda(Pengguna $aktor, Tiket $tiket): bool
    {
        return in_array($tiket->satuanTujuan->jenis, self::JENIS_POLRES, true)
            && in_array($tiket->status, [StatusTiket::Terkirim, StatusTiket::DalamPenanganan], true)
            && $this->penugasanBerlaku($aktor, $tiket)->contains(fn ($item) => in_array(Hak::TiketKembalikan->value, $item->hak, true)
                && in_array($item->cakupan->jenis, self::JENIS_POLRES, true));
    }

    /**
     * Polres menolak tiket (bukan wilayahnya) dengan alasan wajib. Tiket kembali Terkirim di Polda pengirim, atau Polda
     * induk bila Mabes mengirim langsung ke Polres; Polda lalu meneruskan ke Polres yang benar. Batas penanganan tidak berubah.
     */
    public function kembalikanKePolda(Tiket $tiket, Pengguna $aktor, string $alasan): Tiket
    {
        DB::transaction(function () use ($tiket, $aktor, $alasan) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);

            if (! $this->bolehKembalikanKePolda($aktor, $terkini)) {
                throw new AuthorizationException('Hanya Polres tujuan yang dapat menolak tiket ini.');
            }
            $this->wajibCatatan($alasan, 'Tulis alasan mengapa tiket ini bukan wilayah Anda.');

            $asal = $terkini->satuanTujuan()->firstOrFail();
            $polda = $terkini->teruskan_dari_satuan_id ? Satuan::find($terkini->teruskan_dari_satuan_id) : $asal->induk;
            while ($polda && $polda->jenis !== 'polda') {
                $polda = $polda->induk;
            }
            if (! $polda || ! $polda->aktif) {
                throw new DomainException('Polda induk tiket ini tidak ditemukan.');
            }

            $dari = $terkini->status;
            $this->poin->catatSebelumAlih($terkini, $aktor);
            $terkini->update([
                'satuan_tujuan_id' => $polda->id, 'teruskan_dari_satuan_id' => null, 'pic_pengguna_id' => null,
                'status' => StatusTiket::Terkirim, 'dialihkan_pada' => now(),
            ]);
            $this->cabutDisposisi($terkini);

            TiketStatusLog::create([
                'tiket_id' => $terkini->id, 'dari' => $dari, 'ke' => StatusTiket::Terkirim, 'oleh_pengguna_id' => $aktor->id,
                'catatan' => $asal->nama.' menolak tiket (bukan wilayahnya) dan mengembalikannya ke '.$polda->nama.'. Alasan: '.trim($alasan),
                'waktu' => now(),
            ]);
            $this->audit->catat($aktor, 'tiket.kembalikan_polda', 'tiket', $terkini->id, ['satuan_tujuan_id' => $asal->id], ['satuan_tujuan_id' => $polda->id, 'alasan' => trim($alasan)]);

            $notifikasi = app(NotifikasiService::class);
            $notifikasi->kirim($notifikasi->penerimaSatuanTujuan($terkini), 'Tiket ditolak Polres',
                "{$asal->nama} menolak tiket {$terkini->nomor} (bukan wilayahnya): ".trim($alasan).'. Teruskan ke Polres yang benar.', $terkini);
        });

        return $tiket->refresh();
    }

    /**
     * Command Center mengalihkan tiket yang salah wilayah ke satuan lain (blueprint "salah wilayah →
     * reassignment tercatat"). PIC dilepas, tiket kembali Terkirim, dan jam KPI satuan baru mulai dari sini.
     * Batas penanganan tidak berubah.
     */
    public function alihkan(Tiket $tiket, Pengguna $aktor, Satuan $tujuan, string $alasan): Tiket
    {
        DB::transaction(function () use ($tiket, $aktor, $tujuan, $alasan) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);

            if (! $this->boleh($aktor, $terkini, Hak::TiketBuat)) {
                throw new AuthorizationException('Peran Anda tidak boleh mengalihkan tiket.');
            }

            if ($terkini->status->selesai()) {
                throw new DomainException('Tiket yang sudah ditutup tidak dapat diubah.');
            }

            $this->wajibCatatan($alasan, 'Pengalihan tiket wajib memakai alasan.');
            $asal = $terkini->satuanTujuan()->firstOrFail();

            if (! $tujuan->aktif || $tujuan->id === $asal->id || ! in_array($tujuan->jenis, self::JENIS_TUJUAN, true)) {
                throw new DomainException('Pilih Polda tujuan lain yang aktif.');
            }

            if (! $aktor->perananAktif()->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin || str_starts_with($tujuan->path, $item->cakupan->path))) {
                throw new AuthorizationException('Tujuan tiket berada di luar wilayah pengiriman Anda.');
            }

            $dari = $terkini->status;
            // Tiket yang belum dikirim tetap Baru; jam KPI baru berjalan saat dikirim.
            $ke = $dari === StatusTiket::Baru ? StatusTiket::Baru : StatusTiket::Terkirim;
            // Satuan lama tetap menanggung keterlambatan sampai saat ini; satuan baru mulai dengan batas penanganan penuh.
            if ($ke === StatusTiket::Terkirim) {
                $this->poin->catatSebelumAlih($terkini, $aktor);
            }
            $terkini->update([
                'satuan_tujuan_id' => $tujuan->id,
                'teruskan_dari_satuan_id' => null,
                'pic_pengguna_id' => null,
                'status' => $ke,
                'dialihkan_pada' => $dari === StatusTiket::Baru ? null : now(),
                'minta_alih_pada' => null, 'minta_alih_oleh' => null, 'minta_alih_usul_id' => null, 'minta_alih_alasan' => null,
            ] + ($ke === StatusTiket::Terkirim ? [
                'sla_batas_at' => now()->addHours((int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('sla_jam')),
                'sla_sisa_detik' => null,
                'sla_peringatan_pada' => null,
            ] : []));

            // Link penanganan satuan lama tidak berlaku untuk satuan baru.
            $this->cabutDisposisi($terkini);

            TiketStatusLog::create([
                'tiket_id' => $terkini->id,
                'dari' => $dari,
                'ke' => $ke,
                'oleh_pengguna_id' => $aktor->id,
                'catatan' => 'Dialihkan dari '.$asal->nama.' ke '.$tujuan->nama.'. Alasan: '.trim($alasan),
                'waktu' => now(),
            ]);

            $this->audit->catat($aktor, 'tiket.alihkan', 'tiket', $terkini->id,
                ['satuan_tujuan_id' => $asal->id], ['satuan_tujuan_id' => $tujuan->id, 'alasan' => trim($alasan)]);

            if ($ke === StatusTiket::Terkirim) {
                $notifikasi = app(NotifikasiService::class);
                $penerima = $notifikasi->penerimaTiket($terkini, [PeranKode::Supervisor, PeranKode::PiketSpkt])
                    ->merge($notifikasi->penerimaOperatorPolda($terkini))->unique('id');
                $notifikasi->kirim($penerima, 'Tiket dialihkan', "Tiket {$terkini->nomor} dialihkan ke satuan Anda.", $terkini);
            }
        });

        return $tiket->refresh();
    }

    /**
     * Polda tujuan menyatakan tiket bukan wilayahnya dan mengembalikannya ke Mabes, boleh dengan usulan Polda yang benar.
     * Tiket tetap di Polda ini sampai Mabes mengalihkan atau menolak; jam Indeks Kinerja Polda berhenti dihitung dari sini
     * (lihat PoinRespons::catatSebelumAlih).
     */
    public function mintaAlih(Tiket $tiket, Pengguna $aktor, ?Satuan $usul, string $alasan): Tiket
    {
        DB::transaction(function () use ($tiket, $aktor, $usul, $alasan) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);

            if (! $this->bolehMintaAlih($aktor, $terkini)) {
                throw new AuthorizationException('Hanya Polda tujuan yang dapat mengembalikan tiket ke Mabes.');
            }
            if ($terkini->status->selesai() || $terkini->status === StatusTiket::Baru) {
                throw new DomainException('Tiket ini tidak sedang ditangani Polda.');
            }
            if ($terkini->minta_alih_pada !== null) {
                throw new DomainException('Tiket ini sudah dikembalikan ke Mabes dan menunggu keputusan.');
            }
            $this->wajibCatatan($alasan, 'Tulis alasan mengapa tiket ini bukan wilayah Anda.');
            if ($usul && (! $usul->aktif || $usul->jenis !== 'polda' || $usul->id === $terkini->satuan_tujuan_id)) {
                throw new DomainException('Usulan harus Polda lain yang aktif.');
            }

            $terkini->update([
                'minta_alih_pada' => now(), 'minta_alih_oleh' => $aktor->id,
                'minta_alih_usul_id' => $usul?->id, 'minta_alih_alasan' => trim($alasan),
            ]);
            $asal = $terkini->satuanTujuan()->firstOrFail();
            TiketStatusLog::create([
                'tiket_id' => $terkini->id, 'dari' => $terkini->status, 'ke' => $terkini->status, 'oleh_pengguna_id' => $aktor->id,
                'catatan' => $asal->nama.' menyatakan bukan wilayahnya dan mengembalikan tiket ke Mabes'
                    .($usul ? ' (usul: '.$usul->nama.')' : '').'. Alasan: '.trim($alasan),
                'waktu' => now(),
            ]);
            $this->audit->catat($aktor, 'tiket.minta_alih', 'tiket', $terkini->id, null, ['usul_satuan_id' => $usul?->id, 'alasan' => trim($alasan)]);

            $notifikasi = app(NotifikasiService::class);
            $notifikasi->kirim($notifikasi->penerimaMabes(), 'Tiket dikembalikan: salah wilayah',
                "{$asal->nama} menyatakan tiket {$terkini->nomor} bukan wilayahnya".($usul ? ", usul ke {$usul->nama}" : '').'. Alihkan atau tetapkan tetap di Polda ini.', $terkini);
        });

        return $tiket->refresh();
    }

    /** Mabes menolak pengembalian: tiket tetap di Polda tujuan dan Polda diberi tahu. */
    /**
     * Hak validasi bawaan peran hanya ada di tingkat Polda (Pengguna::semuaPeranan). Validasi Mabes pada
     * semua tiket ditambahkan di hakUntuk dan sengaja tidak dihitung: Mabes tidak mengembalikan tiket ke dirinya.
     */
    public function bolehMintaAlih(Pengguna $aktor, Tiket $tiket): bool
    {
        return $this->penugasanBerlaku($aktor, $tiket)->contains(fn ($item) => in_array(Hak::TiketValidasi->value, $item->hak, true));
    }

    public function tolakMintaAlih(Tiket $tiket, Pengguna $aktor, string $catatan): Tiket
    {
        DB::transaction(function () use ($tiket, $aktor, $catatan) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);

            if (! $this->boleh($aktor, $terkini, Hak::TiketBuat)) {
                throw new AuthorizationException('Peran Anda tidak boleh memutuskan pengembalian tiket.');
            }
            if ($terkini->minta_alih_pada === null) {
                throw new DomainException('Tidak ada permintaan pengembalian pada tiket ini.');
            }
            $this->wajibCatatan($catatan, 'Tulis alasan tiket tetap di Polda ini.');

            $asal = $terkini->satuanTujuan()->firstOrFail();
            $terkini->update(['minta_alih_pada' => null, 'minta_alih_oleh' => null, 'minta_alih_usul_id' => null, 'minta_alih_alasan' => null]);
            TiketStatusLog::create([
                'tiket_id' => $terkini->id, 'dari' => $terkini->status, 'ke' => $terkini->status, 'oleh_pengguna_id' => $aktor->id,
                'catatan' => 'Mabes menetapkan tiket tetap di '.$asal->nama.'. Catatan: '.trim($catatan),
                'waktu' => now(),
            ]);
            $this->audit->catat($aktor, 'tiket.tolak_minta_alih', 'tiket', $terkini->id, null, ['catatan' => trim($catatan)]);

            $notifikasi = app(NotifikasiService::class);
            $notifikasi->kirim($notifikasi->penerimaSatuanTujuan($terkini), 'Tiket tetap di satuan Anda',
                "Mabes menetapkan tiket {$terkini->nomor} tetap ditangani {$asal->nama}: ".trim($catatan), $terkini);
        });

        return $tiket->refresh();
    }

    /**
     * Menandai tiket sebagai penanganan kolaborasi dengan penggiat media sosial atau homeless media.
     * Berlaku sebelum tiket ditutup. Dilakukan Supervisor atau Piket di satuan tujuan.
     */
    public function tandaiKolaborasiMedia(Tiket $tiket, Pengguna $aktor, bool $aktif): Tiket
    {
        if (! $this->boleh($aktor, $tiket, Hak::TiketKolaborasi)) {
            throw new AuthorizationException('Peran Anda tidak dapat menandai kolaborasi media.');
        }

        if ($tiket->status->selesai()) {
            throw new DomainException('Tiket yang sudah ditutup tidak dapat diubah.');
        }

        $sebelum = ['kolaborasi_media' => $tiket->kolaborasi_media];
        $tiket->update(['kolaborasi_media' => $aktif]);

        $this->audit->catat($aktor, 'tiket.kolaborasi_media', 'tiket', $tiket->id, $sebelum, ['kolaborasi_media' => $aktif]);

        return $tiket->refresh();
    }

    public function komentar(Tiket $tiket, Pengguna $aktor, string $isi): TiketKomentar
    {
        if ($tiket->status->selesai()) {
            throw new DomainException('Tiket yang sudah ditutup tidak dapat diubah.');
        }

        if (! $this->boleh($aktor, $tiket, Hak::TiketKomentar)) {
            throw new AuthorizationException('Peran Anda tidak punya hak menulis komentar pada tiket ini.');
        }

        return $this->catatKomentar($tiket, $aktor, $isi);
    }

    /** Pembuat tiket (hak tiket.buat) atau penulis komentar tiket ini boleh melampirkan sumber topik ke tiket yang masih berjalan. */
    public function bolehLampirkan(Pengguna $aktor, Tiket $tiket): bool
    {
        return ! $tiket->status->selesai()
            && ($aktor->punyaHak(Hak::TiketBuat) || $this->boleh($aktor, $tiket, Hak::TiketKomentar));
    }

    /** Catat sumber tambahan dari satu topik sebagai komentar tiket, pengganti membuat tiket kedua untuk kejadian yang sama. */
    public function lampirkanSumberTopik(Tiket $tiket, Pengguna $aktor, string $isi): TiketKomentar
    {
        if (! $this->bolehLampirkan($aktor, $tiket)) {
            throw new AuthorizationException('Peran Anda tidak boleh melampirkan sumber ke tiket ini, atau tiket sudah ditutup.');
        }

        return $this->catatKomentar($tiket, $aktor, $isi);
    }

    /** Simpan komentar yang haknya sudah diperiksa; komentar pertama Piket SPKT memulai penanganan. */
    private function catatKomentar(Tiket $tiket, Pengguna $aktor, string $isi): TiketKomentar
    {
        $komentar = TiketKomentar::create([
            'tiket_id' => $tiket->id,
            'pengguna_id' => $aktor->id,
            'isi' => $isi,
            'waktu' => now(),
        ]);

        $this->audit->catat($aktor, 'tiket.komentar', 'tiket', $tiket->id, null, ['komentar_id' => $komentar->id]);

        if ($tiket->status === StatusTiket::Terkirim && $this->peranUntuk($aktor, $tiket)->contains(PeranKode::PiketSpkt) && $this->boleh($aktor, $tiket, Hak::TiketMulai)) {
            $this->ubahStatus($tiket, $aktor, StatusTiket::DalamPenanganan, 'Komentar penanganan pertama dari Piket SPKT.');
        }

        return $komentar;
    }

    /**
     * Simpan berkas foto, video, atau PDF ke disk privat (nama acak, hash SHA-256), lalu catat sebagai
     * bukti. Jenis ditentukan dari isi berkas. Hak akses diperiksa sebelum berkas ditulis.
     */
    public function unggahBerkas(Tiket $tiket, ?Pengguna $aktor, UploadedFile $berkas, string $tahap = 'respons', array $dariLink = [], bool $tahanTransisi = false): TiketBukti
    {
        $hash = hash_file('sha256', $berkas->getRealPath());
        $this->pastikanBolehUnggahBukti($tiket, $aktor, $tahap, $dariLink['tautan'] ?? null, $hash, $dariLink);

        $mime = (string) $berkas->getMimeType();
        $jenis = match (true) {
            $mime === 'application/pdf' => 'dokumen',
            str_starts_with($mime, 'video/') => 'video',
            default => 'foto',
        };

        $path = $berkas->storeAs('bukti/'.$tiket->id, Str::random(40).'.'.$berkas->extension(), config('filesystems.default'));

        return $this->tambahBukti($tiket, $aktor, $jenis, null, $path, $hash, $tahap, $dariLink, tahanTransisi: $tahanTransisi);
    }

    /** Kirim ganda (klik dua kali, kirim ulang) tidak mencatat berkas yang sama lagi; berkas yang sama setelah tiket dibuka kembali tetap diterima. */
    private function berkasSudahTersimpan(Tiket $tiket, string $tahap, string $hash, array $dariLink): bool
    {
        return TiketBukti::where(['tiket_id' => $tiket->id, 'tahap' => $tahap, 'sha256' => $hash, 'disposisi_id' => $dariLink['disposisi_id'] ?? null])
            ->where('waktu', '>=', now()->subMinute())->exists();
    }

    /**
     * Ubah satu berkas bukti menjadi daftar, agar form lama (satu berkas) dan form baru (banyak berkas)
     * memakai aturan yang sama. Panggil sebelum validasi.
     */
    public static function normalisasiBerkas(\Illuminate\Http\Request $request): void
    {
        $berkas = $request->files->get('berkas');

        if ($berkas instanceof UploadedFile) {
            $request->files->set('berkas', [$berkas]);
        }
    }

    /**
     * Unggah beberapa berkas dan tautan sekaligus. Berkas kembar (isi sama) dilewati; tautan tambahan
     * disimpan pada bukti pertama. Semua berhasil atau tidak ada yang tersimpan.
     *
     * @param  list<UploadedFile>  $berkas
     * @param  array<string, mixed>  $dariLink
     * @return list<TiketBukti>
     */
    public function unggahBanyak(Tiket $tiket, ?Pengguna $aktor, array $berkas, string $tahap = 'respons', array $dariLink = []): array
    {
        $tautanTambahan = $dariLink['tautan_tambahan'] ?? [];
        unset($dariLink['tautan_tambahan']);
        $unik = [];
        foreach ($berkas as $item) {
            $hash = hash_file('sha256', $item->getRealPath());
            if (! $this->berkasSudahTersimpan($tiket, $tahap, $hash, $dariLink)) {
                $unik[$hash] ??= $item;
            }
        }

        $dibuat = [];

        if ($unik === []) {
            $tautan = array_values(array_filter([$dariLink['tautan'] ?? null, ...$tautanTambahan]));
            $detail = $dariLink;
            unset($detail['tautan']);

            return DB::transaction(function () use ($tiket, $aktor, $tautan, $tahap, $detail) {
                return array_map(fn (string $url) => $this->tambahBukti($tiket, $aktor, 'tautan', $url, tahap: $tahap, dariLink: $detail), $tautan);
            });

        }

        try {
            DB::transaction(function () use ($tiket, $aktor, $unik, $tahap, $dariLink, $tautanTambahan, &$dibuat) {
                foreach ($unik as $item) {
                    $dibuat[] = $this->unggahBerkas($tiket, $aktor, $item, $tahap, $dariLink);
                }

                $detailTautan = $dariLink;
                unset($detailTautan['tautan']);
                foreach ($tautanTambahan as $url) {
                    $dibuat[] = $this->tambahBukti($tiket, $aktor, 'tautan', $url, tahap: $tahap,
                        dariLink: $detailTautan, tautanPenyelesaianTambahan: $tahap === 'penyelesaian');
                }
            });
        } catch (\Throwable $galat) {
            foreach ($dibuat as $bukti) {
                if ($bukti->berkas_path) {
                    \Illuminate\Support\Facades\Storage::disk(config('filesystems.default'))->delete($bukti->berkas_path);
                }
            }

            throw $galat;
        }

        return $dibuat;
    }

    /** Simpan bukti dalam kelompok postingan; setiap foto mewarisi tautan postingannya. */
    public function unggahPerPostingan(Tiket $tiket, ?Pengguna $aktor, array $postingan, string $tahap, array $dariLink = []): array
    {
        $dibuat = [];
        $berkasTersimpan = [];

        try {
            DB::transaction(function () use ($tiket, $aktor, $postingan, $tahap, $dariLink, &$dibuat, &$berkasTersimpan) {
                // Kunci respond dulu: kiriman ganda serentak harus menunggu kiriman pertama tersimpan sebelum cek berkas kembar.
                Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
                $kelompok = [];
                foreach ($postingan as $item) {
                    $tautan = trim((string) ($item['tautan'] ?? ''));
                    $berkas = $item['berkas'] ?? [];
                    $unik = [];
                    foreach ($berkas as $file) {
                        $hash = hash_file('sha256', $file->getRealPath());
                        if (! $this->berkasSudahTersimpan($tiket, $tahap, $hash, $dariLink)) {
                            $unik[$hash] ??= $file;
                        }
                    }
                    if ($unik !== [] || $tautan !== '') {
                        $kelompok[] = ['tautan' => $tautan !== '' ? $tautan : null, 'berkas' => array_values($unik)];
                    }
                }

                $entri = [];
                foreach ($kelompok as $item) {
                    if ($item['berkas'] === []) {
                        $entri[] = ['berkas' => null, 'tautan' => $item['tautan']];
                        continue;
                    }
                    foreach ($item['berkas'] as $file) {
                        $entri[] = ['berkas' => $file, 'tautan' => $item['tautan']];
                    }
                }

                foreach ($entri as $index => $item) {
                    $tahanTransisi = $index < count($entri) - 1;
                    if ($item['berkas']) {
                        $bukti = $this->unggahBerkas($tiket, $aktor, $item['berkas'], $tahap, $dariLink + ['tautan' => $item['tautan']], $tahanTransisi);
                        $dibuat[] = $bukti;
                        if ($bukti->berkas_path) {
                            $berkasTersimpan[] = $bukti->berkas_path;
                        }
                    } else {
                        $dibuat[] = $this->tambahBukti($tiket, $aktor, 'tautan', $item['tautan'], tahap: $tahap, dariLink: $dariLink, tahanTransisi: $tahanTransisi);
                    }
                }
            });
        } catch (\Throwable $galat) {
            foreach ($berkasTersimpan as $path) {
                \Illuminate\Support\Facades\Storage::disk(config('filesystems.default'))->delete($path);
            }
            throw $galat;
        }

        return $dibuat;
    }

    /**
     * Hak "Unggah bukti" berlaku di semua tahap. Pada tiket ke Polda, pemegang "Mulai penanganan" otomatis
     * mendapat hak ini (lihat hakUntuk), jadi Polda menangani tiketnya sendiri sampai diajukan ke Mabes.
     */
    public function bolehUnggahBukti(Tiket $tiket, Pengguna $aktor, string $tahap = 'respons'): bool
    {
        return $this->boleh($aktor, $tiket, Hak::TiketBukti);
    }

    /**
     * Tanpa pengguna, unggahan hanya sah dari link penanganan (`$dariLink` berisi disposisi_id yang sudah
     * dicek aktif).
     *
     * @param  array<string, mixed>  $dariLink
     */
    private function pastikanBolehUnggahBukti(Tiket $tiket, ?Pengguna $aktor, string $tahap, ?string $tautan, ?string $sha256, array $dariLink = []): void
    {
        if ($tiket->status->selesai()) {
            throw new DomainException('Tiket yang sudah ditutup tidak dapat diubah.');
        }

        if (! in_array($tahap, ['respons', 'penyelesaian'], true)) {
            throw new DomainException('Tahap bukti harus respons atau penyelesaian.');
        }

        $disposisi = isset($dariLink['disposisi_id'])
            ? TiketDisposisi::query()->where('tiket_id', $tiket->id)->find($dariLink['disposisi_id'])
            : null;

        if ($aktor === null ? ! $disposisi?->aktif() : ! $this->bolehUnggahBukti($tiket, $aktor, $tahap)) {
            throw new AuthorizationException('Peran Anda tidak punya hak mengunggah bukti pada tiket ini.');
        }

        if ($aktor === null && $tiket->status === StatusTiket::Baru) {
            throw new DomainException('Tiket belum dikirim.');
        }

        if ($tahap !== 'penyelesaian') {
            return;
        }

        $respons = TiketBukti::where('tiket_id', $tiket->id)->where('tahap', 'respons');

        // Penerima link harus merespons sendiri dulu; respons penerima lain tidak mewakili.
        if (! (clone $respons)->when($disposisi, fn ($q) => $q->where('disposisi_id', $disposisi->id))->exists()) {
            throw new DomainException('Unggah bukti respons awal sebelum bukti penyelesaian.');
        }

        if (($sha256 !== null && (clone $respons)->where('sha256', $sha256)->exists())
            || ($tautan !== null && (clone $respons)->where('tautan', $tautan)->exists())) {
            throw new DomainException('Bukti penyelesaian tidak boleh sama dengan bukti respons awal.');
        }
    }

    /** Hanya pengunggah yang boleh mengubah bukti: akun pengunggah, atau penerima link yang mengunggahnya. */
    private function pastikanPengunggah(TiketBukti $bukti, ?Pengguna $aktor, ?TiketDisposisi $lewat, string $pesan): void
    {
        $sah = ($aktor === null) !== ($lewat === null) && ($aktor !== null
            ? $bukti->diunggah_oleh === $aktor->id
            : $lewat->aktif() && $lewat->tiket_id === $bukti->tiket_id && $bukti->disposisi_id === $lewat->id);

        if (! $sah) {
            throw new AuthorizationException($pesan);
        }
    }

    /**
     * Pengunggah memperbaiki tautan bukti sampai tiket divalidasi (status apa pun selain selesai), tanpa mengubah
     * status tiket. Baris bukti append-only, jadi diubah lewat query builder (tanpa event model); nilai lama
     * tersimpan di catatan riwayat.
     */
    public function perbaikiTautan(Tiket $tiket, ?Pengguna $aktor, TiketBukti $bukti, string $tautan, ?TiketDisposisi $lewat = null): void
    {
        DB::transaction(function () use ($tiket, $aktor, $bukti, $tautan, $lewat) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            $terkunci = TiketBukti::query()->lockForUpdate()->find($bukti->id);

            if (! $terkunci || $terkunci->tiket_id !== $terkini->id || $terkunci->tautan === null) {
                throw new DomainException('Bukti ini tidak punya tautan yang bisa diperbaiki.');
            }

            $this->pastikanPengunggah($terkunci, $aktor, $lewat, 'Hanya pengunggah bukti yang boleh memperbaiki tautannya.');

            if ($terkini->status->selesai()) {
                throw new DomainException('Tautan tidak bisa diperbaiki lagi karena tiket sudah ditutup.');
            }

            $tautan = trim($tautan);
            if (strlen($tautan) > 2048 || ! preg_match('#^https?://[^\s]+$#i', $tautan) || ! filter_var($tautan, FILTER_VALIDATE_URL)) {
                throw new DomainException('Tautan harus diawali http:// atau https:// dan berupa alamat yang benar.');
            }

            if ($terkunci->tahap === 'penyelesaian'
                && TiketBukti::where('tiket_id', $terkini->id)->where('tahap', 'respons')->where('tautan', $tautan)->exists()) {
                throw new DomainException('Bukti penyelesaian tidak boleh sama dengan bukti respons awal.');
            }

            TiketBukti::query()->whereKey($terkunci->id)->update(['tautan' => $tautan, 'diubah_pada' => now()]);

            $this->audit->catat($aktor, 'tiket.bukti.tautan', 'tiket', $terkini->id, ['tautan' => $terkunci->tautan], ['tautan' => $tautan, 'bukti_id' => $terkunci->id] + ($lewat ? ['disposisi_id' => $lewat->id] : []));
        });
    }

    /**
     * Pengunggah mengganti foto/PDF bukti sampai tiket divalidasi, tanpa mengubah status tiket. Berkas lama tidak dihapus dari
     * disk (jejak bukti); lokasinya tersimpan di catatan riwayat. Baris diubah lewat query builder (append-only).
     */
    public function gantiBerkas(Tiket $tiket, ?Pengguna $aktor, TiketBukti $bukti, UploadedFile $berkas, ?TiketDisposisi $lewat = null): void
    {
        DB::transaction(function () use ($tiket, $aktor, $bukti, $berkas, $lewat) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            $terkunci = TiketBukti::query()->lockForUpdate()->find($bukti->id);

            if (! $terkunci || $terkunci->tiket_id !== $terkini->id || ! $terkunci->berkas_path || $terkunci->jenis === 'video') {
                throw new DomainException('Bukti ini tidak punya foto yang bisa diganti.');
            }

            // Akun web mana pun yang melihat tiket boleh mengganti foto sampai tiket ditutup; penerima link hanya fotonya sendiri.
            if ($aktor === null) {
                $this->pastikanPengunggah($terkunci, $aktor, $lewat, 'Hanya pengunggah bukti yang boleh mengganti fotonya.');
            }

            if ($terkini->status->selesai()) {
                throw new DomainException('Foto tidak bisa diganti lagi karena tiket sudah ditutup.');
            }

            $hash = hash_file('sha256', $berkas->getRealPath());
            if ($terkunci->tahap === 'penyelesaian'
                && TiketBukti::where('tiket_id', $terkini->id)->where('tahap', 'respons')->where('sha256', $hash)->exists()) {
                throw new DomainException('Bukti penyelesaian tidak boleh sama dengan bukti respons awal.');
            }

            $jenis = $berkas->getMimeType() === 'application/pdf' ? 'dokumen' : 'foto';
            $path = $berkas->storeAs('bukti/'.$terkini->id, Str::random(40).'.'.$berkas->extension(), config('filesystems.default'));

            TiketBukti::query()->whereKey($terkunci->id)->update(['berkas_path' => $path, 'sha256' => $hash, 'jenis' => $jenis, 'diubah_pada' => now()]);

            $this->audit->catat($aktor, 'tiket.bukti.berkas', 'tiket', $terkini->id, ['berkas_path' => $terkunci->berkas_path, 'sha256' => $terkunci->sha256], ['berkas_path' => $path, 'sha256' => $hash, 'bukti_id' => $terkunci->id] + ($lewat ? ['disposisi_id' => $lewat->id] : []));
        });
    }

    /**
     * Pemegang hak "Unggah bukti" menghapus foto/berkas bukti selama tiket belum diajukan atau ditutup. Berkas ikut
     * dihapus dari disk; yang tersisa di jejak hanya catatan audit (lokasi, hash, tahap). Bila baris juga memuat tautan,
     * hanya berkasnya dilepas dan tautan tetap sebagai bukti tautan. Baris append-only, jadi lewat query builder.
     */
    public function hapusBerkas(Tiket $tiket, Pengguna $aktor, TiketBukti $bukti): void
    {
        $path = DB::transaction(function () use ($tiket, $aktor, $bukti) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            $terkunci = TiketBukti::query()->lockForUpdate()->find($bukti->id);

            if (! $terkunci || $terkunci->tiket_id !== $terkini->id || ! $terkunci->berkas_path) {
                throw new DomainException('Bukti ini tidak punya foto yang bisa dihapus.');
            }

            if (! $this->bolehUnggahBukti($terkini, $aktor, $terkunci->tahap)) {
                throw new AuthorizationException('Peran Anda tidak punya hak menghapus bukti pada tiket ini.');
            }

            if ($terkini->status->selesai() || $terkini->status === StatusTiket::MenungguValidasi) {
                throw new DomainException('Foto tidak bisa dihapus karena tiket sudah diajukan atau ditutup.');
            }

            // Respons awal adalah syarat bukti penyelesaian; hapus penyelesaiannya lebih dulu.
            if ($terkunci->tahap !== 'penyelesaian'
                && TiketBukti::where('tiket_id', $terkini->id)->where('tahap', 'penyelesaian')->exists()
                && ! TiketBukti::where('tiket_id', $terkini->id)->where('tahap', '!=', 'penyelesaian')->where('id', '!=', $terkunci->id)->exists()) {
                throw new DomainException('Hapus bukti penyelesaian lebih dulu, baru respons awal.');
            }

            $baris = TiketBukti::query()->whereKey($terkunci->id);
            $terkunci->tautan !== null
                ? $baris->update(['berkas_path' => null, 'sha256' => null, 'jenis' => 'tautan', 'diubah_pada' => now()])
                : $baris->delete();

            $this->audit->catat($aktor, 'tiket.bukti.hapus', 'tiket', $terkini->id,
                ['bukti_id' => $terkunci->id, 'tahap' => $terkunci->tahap, 'jenis' => $terkunci->jenis, 'berkas_path' => $terkunci->berkas_path, 'sha256' => $terkunci->sha256, 'tautan' => $terkunci->tautan], null);

            return $terkunci->berkas_path;
        });

        \Illuminate\Support\Facades\Storage::disk(config('filesystems.default'))->delete($path);
    }

    /**
     * Penerima link mengirim ulang ke validator setelah tiket dikembalikan: perlu bukti penyelesaian lengkap dan
     * perubahan (bukti diganti/baru atau hasil cek) sejak batas ulang. Diajukan otomatis bila bagian lain sudah lengkap.
     */
    public function kirimUlangDariLink(Tiket $tiket, TiketDisposisi $disposisi): void
    {
        DB::transaction(function () use ($tiket, $disposisi) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);

            if ($disposisi->tiket_id !== $terkini->id || ! $disposisi->aktif()) {
                throw new AuthorizationException('Link penanganan ini sudah tidak berlaku.');
            }

            if ($terkini->status !== StatusTiket::Dikembalikan) {
                throw new DomainException('Tiket tidak sedang dikembalikan.');
            }

            $sejak = $terkini->batasUlang();
            $bukti = $disposisi->bukti()->penyelesaianLengkap();

            if (! (clone $bukti)->exists()) {
                throw new DomainException('Unggah bukti penyelesaian lebih dulu.');
            }

            if ($sejak && ! ($disposisi->bukti()->where(fn ($q) => $q->where('waktu', '>', $sejak)->orWhere('diubah_pada', '>', $sejak))->exists()
                || $terkini->hasilCek()->where('disposisi_id', $disposisi->id)->where('waktu', '>', $sejak)->exists())) {
                throw new DomainException('Ganti foto/tautan yang salah atau unggah bukti baru dulu, baru kirim ulang.');
            }

            TiketDisposisi::query()->whereKey($disposisi->id)->update(['dikirim_ulang_pada' => now()]);
            $this->audit->catat(null, 'tiket.kirim_ulang', 'tiket', $terkini->id, null, ['disposisi_id' => $disposisi->id]);
        });

        $this->ajukanBilaLengkap($tiket, null, 'Penerima link mengirim ulang setelah tiket dikembalikan.');
    }

    /**
     * Catat bukti. Bukti respons pertama memindahkan tiket Terkirim ke Dalam Penanganan; bukti
     * penyelesaian memindahkannya ke Menunggu Validasi.
     */
    public function tambahBukti(Tiket $tiket, ?Pengguna $aktor, string $jenis, ?string $tautan = null, ?string $berkasPath = null, ?string $sha256 = null, string $tahap = 'respons', array $dariLink = [], bool $tautanPenyelesaianTambahan = false, bool $tahanTransisi = false): TiketBukti
    {
        [$bukti, $baru] = DB::transaction(function () use ($tiket, $aktor, $jenis, $tautan, $berkasPath, $sha256, $tahap, $dariLink, $tautanPenyelesaianTambahan, $tahanTransisi) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);
            $tautan = $tautan ?? $dariLink['tautan'] ?? null;
            $this->pastikanBolehUnggahBukti($terkini, $aktor, $tahap, $tautan, $sha256, $dariLink);

            $tindakanLengkap = array_key_exists($dariLink['tindakan'] ?? '', config('ews.jenis_tindakan'));
            $buktiUtamaTersedia = $tautanPenyelesaianTambahan && $tautan && $tindakanLengkap
                && TiketBukti::penyelesaianLengkap()->where('tiket_id', $terkini->id)->exists();

            // Tautan opsional sejak 1 Des 2026: penyelesaian cukup berkas dan jenis tindakan.
            if ($tahap === 'penyelesaian' && (! $berkasPath || ! $tindakanLengkap) && ! $buktiUtamaTersedia) {
                throw new DomainException('Bukti penyelesaian wajib memuat berkas dan tindakan.');
            }

            $bukti = TiketBukti::create($dariLink + [
                'tiket_id' => $terkini->id,
                'jenis' => $jenis,
                'tahap' => $tahap,
                'tautan' => $tautan,
                'berkas_path' => $berkasPath,
                'sha256' => $sha256,
                'diunggah_oleh' => $aktor?->id,
                'waktu' => now(),
            ]);

            $this->audit->catat($aktor, 'tiket.bukti', 'tiket', $terkini->id, null, ['bukti_id' => $bukti->id, 'tahap' => $tahap] + $dariLink);

            $baru = null;

            if (! $tahanTransisi && $terkini->status === StatusTiket::Terkirim) {
                $baru = $this->pindahOtomatis($terkini, $aktor, StatusTiket::DalamPenanganan, 'Bukti respons awal diunggah.');
            }

            if (! $tahanTransisi && $tahap === 'penyelesaian' && in_array($terkini->status, self::STATUS_BISA_DIAJUKAN, true)
                && ! ($terkini->status === StatusTiket::Dikembalikan && $aktor !== null) && $this->kurangUntukValidasi($terkini, true) === null) {
                $baru = $this->pindahOtomatis($terkini, $aktor, StatusTiket::MenungguValidasi, 'Bukti penyelesaian diunggah.');
            }

            return [$bukti, $baru];
        });

        $tiket->refresh();

        if ($baru !== null) {
            $this->beritahuPerubahan($tiket, $aktor, $baru);
        }

        return $bukti;
    }

    /** Ajukan validasi dan penutupan sama-sama mensyaratkan bukti lengkap (lihat kurangUntukValidasi). */
    private function pastikanBuktiPenyelesaian(Tiket $tiket, bool $wajibHasilCek = false): void
    {
        if (($kurang = $this->kurangUntukValidasi($tiket, $wajibHasilCek)) !== null) {
            throw new DomainException($kurang);
        }
    }

    /**
     * Yang masih kurang sebelum tiket bisa diajukan ke validasi, atau null bila lengkap: bukti penyelesaian
     * lengkap, kerja baru dari setiap penerima link aktif (atau, tanpa penerima, perubahan apa pun) sejak
     * pengembalian atau pembukaan kembali, dan bila diminta hasil cek terakhir yang final. Pengajuan manual
     * tanpa penerima link boleh tanpa hasil cek; pengajuan otomatis selalu menunggu hasil cek final.
     */
    public function kurangUntukValidasi(Tiket $tiket, bool $wajibHasilCek = false): ?string
    {
        $sejak = $tiket->batasUlang();

        if (! $tiket->bukti()->penyelesaianLengkap()->exists()) {
            return 'Unggah bukti penyelesaian lengkap dengan berkas dan tindakan.';
        }

        $belum = $this->penerimaBelumSelesai($tiket);
        if ($belum->isNotEmpty()) {
            return 'Menunggu bukti penyelesaian dari penerima link: '.$belum->map->penerima()->join(', ').'.';
        }

        if ($sejak && ! $tiket->penerimaWajib()->exists()
            && ! $tiket->bukti()->where(fn ($q) => $q->where('waktu', '>', $sejak)->orWhere('diubah_pada', '>', $sejak))->exists()
            && ! $tiket->hasilCek()->where('waktu', '>', $sejak)->exists()) {
            return 'Ganti foto/tautan atau unggah bukti baru sejak tiket dikembalikan.';
        }

        if ($wajibHasilCek) {
            $hasil = $tiket->hasilCekTerakhir()->first()?->hasil;

            if ($hasil === null) {
                return self::HASIL_CEK_BELUM;
            }

            if (! in_array($hasil, HasilCek::HASIL_FINAL, true)) {
                return 'Hasil cek harus Benar, Hoaks, atau Di luar kewenangan. "'.(HasilCek::LABEL[$hasil] ?? $hasil).'" belum cukup.';
            }
        }

        return null;
    }

    /**
     * Yang masih kurang sebelum validator bisa menyetujui dan menutup tiket, atau null bila lengkap.
     */
    public function kurangUntukTutup(Tiket $tiket): ?string
    {
        $hasil = $tiket->hasilCekTerakhir()->first()?->hasil;

        if ($hasil === null) {
            return self::HASIL_CEK_BELUM;
        }

        if (! in_array($hasil, HasilCek::HASIL_FINAL, true)) {
            return 'Hasil cek "'.(HasilCek::LABEL[$hasil] ?? $hasil).'" tidak bisa ditutup sebagai tertangani. Tolak tiket atau kembalikan ke penanganan.';
        }

        return $this->kurangUntukValidasi($tiket);
    }

    /**
     * Penerima link aktif yang belum menyelesaikan bagiannya (lihat Tiket::penyelesaianMenunggu).
     *
     * @return Collection<int, TiketDisposisi>
     */
    public function penerimaBelumSelesai(Tiket $tiket): Collection
    {
        return $tiket->penerimaWajib()->with('satuan')->get()->reject(fn ($d) => $tiket->penyelesaianMenunggu($d))->values();
    }

    /** Dipanggil setelah daftar penerima berkurang atau hasil cek dicatat. */
    public function ajukanBilaLengkap(Tiket $tiket, ?Pengguna $aktor, string $catatan = 'Semua penerima aktif sudah mengunggah penyelesaian.'): void
    {
        $baru = DB::transaction(function () use ($tiket, $aktor, $catatan) {
            $terkini = Tiket::query()->lockForUpdate()->findOrFail($tiket->id);

            // Setelah dikembalikan, akun mengirim ulang sendiri; hanya penerima link yang diajukan otomatis.
            return in_array($terkini->status, self::STATUS_BISA_DIAJUKAN, true) && ! ($terkini->status === StatusTiket::Dikembalikan && $aktor !== null)
                && $this->kurangUntukValidasi($terkini, true) === null
                ? $this->pindahOtomatis($terkini, $aktor, StatusTiket::MenungguValidasi, $catatan)
                : null;
        });

        if ($baru !== null) {
            $this->beritahuPerubahan($tiket->refresh(), $aktor, $baru);
        }
    }

    private function pindahOtomatis(Tiket $tiket, ?Pengguna $aktor, StatusTiket $ke, string $catatan): StatusTiket
    {
        $dari = $tiket->status;
        $tiket->update(['status' => $ke]);

        TiketStatusLog::create([
            'tiket_id' => $tiket->id,
            'dari' => $dari,
            'ke' => $ke,
            'oleh_pengguna_id' => $aktor?->id,
            'catatan' => $catatan,
            'waktu' => now(),
        ]);

        $this->audit->catat($aktor, 'tiket.status', 'tiket', $tiket->id, ['status' => $dari->value], ['status' => $ke->value]);

        return $ke;
    }

    /** Pembuat tiket (Command Center) melihat perubahan status; pelaksana mendapat langkah berikutnya. */
    private function beritahuPerubahan(Tiket $tiket, ?Pengguna $aktor, StatusTiket $status): void
    {
        $notifikasi = app(NotifikasiService::class);
        $pembuat = Pengguna::query()->whereKey($tiket->dibuat_oleh)->where('aktif', true)->get();

        $validator = $status === StatusTiket::MenungguValidasi
            ? $notifikasi->penerimaTiket($tiket, [PeranKode::CommandCenter, PeranKode::Validator, PeranKode::Supervisor]) : collect();
        // Pembuat yang juga validator cukup menerima "Tiket menunggu validasi" di bawah, bukan dua notifikasi.
        $notifikasi->kirim($pembuat->reject(fn (Pengguna $p) => $validator->contains('id', $p->id)), 'Status tiket: '.$status->label(),
            "Tiket {$tiket->nomor} ({$tiket->satuanTujuan->nama}) kini {$status->label()}.", $tiket);

        if ($status === StatusTiket::DalamPenanganan && $aktor !== null) {
            $notifikasi->kirim(collect([$aktor]), 'Segera lakukan tindakan kepolisian',
                "Respons awal tiket {$tiket->nomor} diterima. Lakukan tindakan (patroli, sambang, klarifikasi resmi), publikasikan, lalu unggah bukti penyelesaian.", $tiket);
        }

        if ($status === StatusTiket::MenungguValidasi) {
            $notifikasi->kirim($validator,
                'Tiket menunggu validasi', "Bukti penyelesaian tiket {$tiket->nomor} siap diperiksa.", $tiket);
        }
    }

    /**
     * Hasil cek oleh Polda atau penerima link penanganan. Disimpan terpisah dari status (PRD bagian 6).
     */
    public function catatHasilCek(Tiket $tiket, Pengguna $aktor, string $hasil, ?string $alasan = null): HasilCek
    {
        $catat = DB::transaction(fn () => $this->simpanHasilCek(
            Tiket::query()->lockForUpdate()->findOrFail($tiket->id), $aktor, $hasil, $alasan
        ));
        $this->ajukanBilaLengkap($tiket, $aktor, 'Hasil cek dicatat; bukti penyelesaian sudah lengkap.');

        return $catat;
    }

    public function tahapBisaCatatHasilCek(Tiket $tiket): bool
    {
        // Saat menunggu validasi, hasil cek boleh diganti; hasil lama tetap tersimpan sebagai riwayat.
        return in_array($tiket->status, self::STATUS_BISA_DIAJUKAN, true) || $tiket->status === StatusTiket::MenungguValidasi;
    }

    public function bisaNyatakanSalahWilayah(Tiket $tiket): bool
    {
        return $tiket->status === StatusTiket::Terkirim || in_array($tiket->status, self::STATUS_BISA_DIAJUKAN, true);
    }

    /** Kabari semua pengguna di satuan tujuan dan pembuat tiket bahwa link penanganan bergerak. */
    public function beritahuDariLink(Tiket $tiket, string $judul, string $pesan): void
    {
        $notifikasi = app(NotifikasiService::class);
        $penerima = $notifikasi->penerimaSatuanTujuan($tiket)
            ->merge(Pengguna::query()->whereKey($tiket->dibuat_oleh)->where('aktif', true)->get())
            ->unique('id')->values();

        if ($penerima->isNotEmpty()) {
            $notifikasi->kirim($penerima, $judul, $pesan, $tiket);
        }
    }

    /**
     * Penerima link penanganan (Polres) mencatat hasil cek. Tanpa akun: sah hanya bila link masih aktif.
     */
    public function catatHasilCekDariLink(Tiket $tiket, TiketDisposisi $disposisi, string $hasil, ?string $alasan, ?string $nama, ?string $nrp): HasilCek
    {
        $catat = DB::transaction(fn () => $this->simpanHasilCek(
            Tiket::query()->lockForUpdate()->findOrFail($tiket->id), null, $hasil, $alasan, $disposisi, $nama, $nrp
        ));
        $this->ajukanBilaLengkap($tiket, null, 'Hasil cek dicatat lewat link; bukti penyelesaian sudah lengkap.');

        return $catat;
    }

    private function simpanHasilCek(Tiket $tiket, ?Pengguna $aktor, string $hasil, ?string $alasan, ?TiketDisposisi $dariLink = null, ?string $nama = null, ?string $nrp = null): HasilCek
    {
        if ($aktor !== null && ! $this->boleh($aktor, $tiket, Hak::TiketHasilCek)) {
            throw new AuthorizationException('Peran Anda tidak punya hak mencatat hasil cek pada tiket ini.');
        }

        if ($aktor === null && (! $dariLink || $dariLink->tiket_id !== $tiket->id || ! $dariLink->aktif())) {
            throw new AuthorizationException('Link penanganan ini tidak dapat mencatat hasil cek.');
        }

        if ($aktor === null && $dariLink->satuan?->jenis === \App\Models\Satuan::INSTANSI) {
            throw new DomainException('Hasil cek hanya dicatat oleh kepolisian.');
        }

        // "Bukan wilayah kami" boleh sejak link diterima (Terkirim), sebelum ada bukti apa pun.
        if (! ($hasil === 'salah_wilayah' ? $this->bisaNyatakanSalahWilayah($tiket) : $this->tahapBisaCatatHasilCek($tiket))) {
            throw new DomainException('Hasil cek tidak dapat dicatat pada status tiket ini.');
        }

        // Link tanpa PIN tidak boleh mengubah hasil cek setelah tiket diajukan ke validator.
        if ($aktor === null && $tiket->status === StatusTiket::MenungguValidasi) {
            throw new DomainException('Tiket sudah diajukan untuk validasi. Hasil cek tidak bisa diubah lewat link.');
        }

        if (! array_key_exists($hasil, HasilCek::LABEL)) {
            throw new DomainException('Hasil cek tidak dikenal.');
        }

        $alasan = trim((string) $alasan) ?: null;

        // Label Hoaks butuh dasar: sedikitnya satu bukti pada tiket. Tanpa bukti, pakai "belum terverifikasi".
        if ($hasil === 'hoax' && ! TiketBukti::where('tiket_id', $tiket->id)->exists()) {
            throw new DomainException('Label Hoaks hanya dapat diberikan setelah ada bukti pada tiket. Tanpa bukti, pilih "Belum terverifikasi".');
        }

        if (in_array($hasil, HasilCek::WAJIB_ALASAN, true)) {
            $this->wajibCatatan($alasan, 'Hasil "'.HasilCek::LABEL[$hasil].'" wajib disertai alasan.');
        }

        // Kiriman ganda serentak (klik ganda): hasil cek yang sama persis dalam semenit terakhir tidak dicatat dua kali.
        $terakhir = HasilCek::where('tiket_id', $tiket->id)->latest('id')->first();
        if ($terakhir !== null && $terakhir->waktu >= now()->subMinute() && $terakhir->hasil === $hasil && $terakhir->alasan === $alasan
            && $terakhir->dicatat_oleh == $aktor?->id && $terakhir->disposisi_id == $dariLink?->id) {
            return $terakhir;
        }

        $catat = HasilCek::create([
            'tiket_id' => $tiket->id,
            'hasil' => $hasil,
            'alasan' => $alasan,
            'dicatat_oleh' => $aktor?->id,
            'disposisi_id' => $dariLink?->id,
            'nama_pencatat' => $nama,
            'nrp_pencatat' => $nrp,
            'waktu' => now(),
        ]);

        $this->audit->catat($aktor, 'tiket.hasil_cek', 'tiket', $tiket->id, null, ['hasil' => $hasil] + ($dariLink ? ['disposisi_id' => $dariLink->id, 'nama' => $nama, 'nrp' => $nrp] : []));

        return $catat;
    }

    /**
     * Peran dasar yang dimiliki pengguna terhadap tiket ini.
     *
     * @return Collection<int, PeranKode>
     */
    public function peranUntuk(Pengguna $aktor, Tiket $tiket): Collection
    {
        return $this->penugasanBerlaku($aktor, $tiket)->pluck('peran')->unique()->values();
    }

    /** Apakah pengguna punya hak ini terhadap tiket ini (peran yang berlaku untuk tiket). */
    public function boleh(Pengguna $aktor, Tiket $tiket, ?Hak $hak): bool
    {
        return $hak !== null && in_array($hak->value, $this->hakUntuk($aktor, $tiket), true);
    }

    /**
     * Hak yang berlaku terhadap tiket ini.
     *
     * @return list<string>
     */
    public function hakUntuk(Pengguna $aktor, Tiket $tiket): array
    {
        // Hanya-lihat (Kapolri): hak setara Mabes di bawah (validasi, buka kembali) tidak berlaku.
        if ($aktor->hanyaLihat()) {
            return [];
        }

        $penugasan = $this->penugasanBerlaku($aktor, $tiket);
        $hak = $penugasan->flatMap(fn ($item) => $item->hak)->unique();
        $polda = $this->jenisTujuan($tiket) === 'polda';

        // Polda menangani tiketnya sendiri sampai ajukan; yang memvalidasi Mabes (lihat di bawah).
        if ($polda && $hak->contains(Hak::TiketMulai->value)) {
            foreach ([Hak::TiketBukti, Hak::TiketHasilCek, Hak::TiketAjukan] as $tambah) {
                if (! $hak->contains($tambah->value)) {
                    $hak->push($tambah->value);
                }
            }
        }

        // Semua akun Polda boleh mendisposisi (keputusan 6 Des 2026).
        if ($penugasan->contains(fn ($item) => $item->cakupan->jenis === 'polda') && ! $hak->contains(Hak::TiketDisposisi->value)) {
            $hak->push(Hak::TiketDisposisi->value);
        }

        if ($hak->contains(Hak::TiketValidasi->value)
            && ! $penugasan->contains(fn ($item) => in_array(Hak::TiketValidasi->value, $item->hak, true)
                && in_array($item->cakupan->jenis, ['mabes', 'polda'], true))
            && Aduan::query()->where('tiket_id', $tiket->id)->exists()) {
            $hak = $hak->reject(fn ($kode) => $kode === Hak::TiketValidasi->value);
        }

        // Polda memvalidasi tiket Polres di wilayahnya (cakupan penugasan membatasinya; Mabes memvalidasi semuanya). Pada tiket
        // itu Polda mencatat hasil cek sendiri, seperti Mabes, supaya tidak menunggu Polres untuk menutup.
        if ($hak->contains(Hak::TiketValidasi->value) && ! $hak->contains(Hak::TiketHasilCek->value) && $this->poldaDiAtas($tiket, $penugasan)) {
            $hak->push(Hak::TiketHasilCek->value);
        }

        // Mabes memvalidasi semua tiket (setara Super Admin); pada tiket Polda ia satu-satunya validator
        // karena Polda sendiri pelaksananya. Mabes tetap tidak diberi "bukan wilayah kami" (bolehMintaAlih).
        if (! $hak->contains(Hak::TiketValidasi->value)
            && $penugasan->contains(fn ($item) => $item->peran === PeranKode::CommandCenter && $item->cakupan->jenis === 'mabes')) {
            $hak->push(Hak::TiketValidasi->value);
        }

        // Mabes juga boleh membuka kembali tiket mana pun yang sudah tertangani.
        if (! $hak->contains(Hak::TiketBuka->value)
            && $penugasan->contains(fn ($item) => $item->peran === PeranKode::CommandCenter && $item->cakupan->jenis === 'mabes')) {
            $hak->push(Hak::TiketBuka->value);
        }

        // Tiket yang ditugaskan kepada Mabes sendiri: Mabes mengerjakan dan menutupnya sendiri.
        $mabesSendiri = $this->jenisTujuan($tiket) === 'mabes'
            && $penugasan->contains(fn ($item) => $item->peran === PeranKode::CommandCenter && $item->cakupan->jenis === 'mabes');
        if ($mabesSendiri) {
            foreach ([Hak::TiketMulai, Hak::TiketBukti, Hak::TiketHasilCek, Hak::TiketAjukan, Hak::TiketKonfirmasi] as $tambah) {
                if (! $hak->contains($tambah->value)) {
                    $hak->push($tambah->value);
                }
            }
        }

        // Mabes hanya memvalidasi: tidak mengerjakan, mengunggah bukti, atau mengajukan.
        if (! $mabesSendiri && $penugasan->isNotEmpty() && $penugasan->every(fn ($item) => $item->peran === PeranKode::CommandCenter && $item->cakupan->jenis === 'mabes')) {
            $hak = $hak->reject(fn ($kode) => in_array($kode, [Hak::TiketBukti->value, Hak::TiketAjukan->value, Hak::TiketMulai->value, Hak::TiketKonfirmasi->value], true));
        }

        return $hak->values()->all();
    }

    /**
     * Super Admin berlaku untuk semua tiket; peran lain (termasuk Command Center: Mabes berarti semua)
     * untuk satuan dan turunannya.
     */
    private function penugasanBerlaku(Pengguna $aktor, Tiket $tiket): Collection
    {
        $path = $tiket->satuanTujuan()->first()->path;

        return $aktor->perananAktif()->filter(function ($item) use ($path) {
            $dalamCakupan = str_starts_with($path, $item->cakupan->path);

            return match ($item->peran) {
                PeranKode::SuperAdmin => true,
                PeranKode::Operator => $item->cakupan->jenis === 'polda'
                    ? $path === $item->cakupan->path : $dalamCakupan,
                default => $dalamCakupan,
            };
        });
    }

    /**
     * Fungsi awal dari topik isu (config/fungsi.php). Null bila isu tidak punya topik yang dipetakan.
     */
    private function fungsiAwal(array $data): ?string
    {
        if (empty($data['isu_id'])) {
            return null;
        }

        $topik = Isu::query()->with('kataKunci:id,topik')->find($data['isu_id'])?->topik();

        return $topik !== null ? (config('fungsi.topik')[$topik] ?? null) : null;
    }

    /** Untuk tampilan: apakah aktor boleh memvalidasi, yaitu bukan pelaksana tiket ini. */
    public function bukanPelaksana(Tiket $tiket, Pengguna $aktor): bool
    {
        try {
            $this->pastikanValidatorBukanPelaksana($tiket, $aktor);

            return true;
        } catch (DomainException) {
            return false;
        }
    }

    /**
     * Polda yang ditugaskan Mabes mengirim buktinya sendiri dan boleh langsung menutup tiketnya: pengajuan itu
     * sudah validasi. Mabes tetap boleh memvalidasi. Dipertahankan agar tampilan tidak berubah.
     */
    public function perluValidasiMabes(Tiket $tiket): bool
    {
        return false;
    }

    /** Apakah tiket ini di Polres atau Polsek, dan salah satu penugasan itu bercakupan Polda yang membawahinya? */
    private function poldaDiAtas(Tiket $tiket, Collection $penugasan): bool
    {
        return ! in_array($this->jenisTujuan($tiket), ['mabes', 'polda'], true)
            && $penugasan->contains(fn ($item) => $item->cakupan->jenis === 'polda');
    }

    private function pastikanValidatorBukanPelaksana(Tiket $tiket, Pengguna $aktor): void
    {
        if ($tiket->status->selesai()) {
            throw new DomainException('Tiket sudah ditutup.');
        }

        // Super Admin dan Owner (berdasar R1) memegang semua hak, termasuk menutup tiket yang mereka buat, kerjakan, dan cek sendiri.
        if ($aktor->perananAktif()->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin)) {
            return;
        }

        $mabes = $aktor->perananAktif()->contains(fn ($item) => $item->cakupan->jenis === 'mabes');

        // Mabes boleh menutup respon yang ditujukan ke Mabes sendiri (menugaskan dan menutup sendiri).
        if ($mabes && $tiket->satuanTujuan?->jenis === 'mabes') {
            return;
        }

        if ($tiket->pic_pengguna_id === $aktor->id) {
            throw new DomainException('Petugas personil tidak boleh menutup tiket ini sendiri.');
        }

        // Mabes tidak mengerjakan tiket (hakUntuk), jadi bukti lama darinya tidak lagi menahan validasinya.
        if ($mabes) {
            return;
        }

        // Polda di atas Polres yang menangani: hasil cek yang ia catat sendiri tidak menahannya; hanya bukti penyelesaian
        // yang ia unggah sendiri (tidak mungkin pada tiket Polres, tetapi tetap diperiksa).
        $berlaku = $this->penugasanBerlaku($aktor, $tiket);
        // Akun yang juga memegang peran di Polres atau Polsek (pelaksana) tetap terkena aturan pemisahan tugas.
        if ($this->poldaDiAtas($tiket, $berlaku) && $berlaku->every(fn ($item) => in_array($item->cakupan->jenis, ['mabes', 'polda'], true))) {
            if (TiketBukti::where('tiket_id', $tiket->id)->where('tahap', 'penyelesaian')->where('diunggah_oleh', $aktor->id)->exists()) {
                throw new DomainException('Validator tidak boleh menutup tiket yang ia tangani sendiri.');
            }

            return;
        }

        // Polda yang ditugaskan Mabes mengerjakan tiketnya sendiri (Polres tidak punya akun): bukti dan hasil cek
        // darinya sudah validasi, jadi ia boleh langsung menutup.
        if ($tiket->satuanTujuan->jenis === 'polda' && $aktor->perananAktif()->contains(fn ($item) => $item->cakupan->jenis === 'polda')) {
            return;
        }

        if ($tiket->hasilCek()->where('dicatat_oleh', $aktor->id)->exists()) {
            throw new DomainException('Pencatat hasil cek tidak boleh menutup tiket yang sama.');
        }

        // Komentar (arahan) dan pembuatan link penanganan bukan pekerjaan lapangan: Polda yang menyusun arahan dan
        // membuat link ke Polres tetap boleh memvalidasi bukti yang dikirim Polres.
        $pernahMengerjakan = TiketBukti::where('tiket_id', $tiket->id)->where('tahap', 'penyelesaian')->where('diunggah_oleh', $aktor->id)->exists()
            || TiketStatusLog::where('tiket_id', $tiket->id)
                ->where('oleh_pengguna_id', $aktor->id)
                // Memulai penanganan adalah tindakan pengelola (SPKT atau Supervisor), bukan pelaksana lapangan.
                ->whereIn('ke', [StatusTiket::KonfirmasiLapangan->value, StatusTiket::MenungguValidasi->value])
                ->exists();

        if ($pernahMengerjakan) {
            throw new DomainException('Validator tidak boleh menutup tiket yang ia tangani sendiri.');
        }
    }

    private function wajibCatatan(?string $catatan, string $pesan): void
    {
        if (trim((string) $catatan) === '') {
            throw new DomainException($pesan);
        }
    }

    /** Jenis satuan tujuan tiket; memakai relasi yang sudah dimuat supaya daftar tiket tidak membaca satuan per baris. */
    private function jenisTujuan(Tiket $tiket): ?string
    {
        return $tiket->relationLoaded('satuanTujuan') ? $tiket->satuanTujuan?->jenis : $tiket->satuanTujuan()->value('jenis');
    }
}
