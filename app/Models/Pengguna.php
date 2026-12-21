<?php

namespace App\Models;

use App\Enums\Hak;
use App\Enums\PeranKode;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Support\Collection;

#[Fillable(['nama', 'pangkat', 'nrp', 'email', 'satuan_id', 'password', 'aktif', 'harus_ganti_sandi', 'gagal_login', 'terkunci_sampai', 'sandi_diganti_pada', 'zona_waktu'])]
#[Hidden(['password', 'remember_token'])]
class Pengguna extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'pengguna';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'aktif' => 'boolean',
            'harus_ganti_sandi' => 'boolean',
            'gagal_login' => 'integer',
            'terkunci_sampai' => 'datetime',
            'sandi_diganti_pada' => 'datetime',
        ];
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class);
    }

    public function penugasanPeran(): HasMany
    {
        return $this->hasMany(PenugasanPeran::class);
    }

    /**
     * Seluruh penugasan peran yang masih berlaku, tanpa memperhatikan peran yang dipilih untuk sesi.
     *
     * @return Collection<int, PenugasanPeran>
     */
    public function penugasanAktif(): Collection
    {
        return $this->memoPeran()['tugas']
            ->filter(fn (PenugasanPeran $item) => $item->berlaku_sampai === null || $item->berlaku_sampai->isFuture())
            ->values();
    }

    /** Naik setiap penugasan, peran, atau hak akun berubah; memo per instance dengan versi lama dibaca ulang. */
    private static int $versiPeran = 0;

    /** @var array{versi: int, tugas: \Illuminate\Database\Eloquent\Collection<int, PenugasanPeran>, khusus: array<string, bool>}|null */
    private ?array $memoPeran = null;

    /** Menu, tombol, dan pemeriksaan hak memanggil perananAktif() puluhan kali per halaman: baca sekali per instance. */
    private function memoPeran(): array
    {
        if ($this->memoPeran === null || $this->memoPeran['versi'] !== self::$versiPeran) {
            $this->memoPeran = [
                'versi' => self::$versiPeran,
                // Daftar akun (komentar, calon PIC) memuat penugasanPeran sekaligus; dipakai sekali, sesudah itu kueri baru.
                'tugas' => $this->memoPeran === null && $this->relationLoaded('penugasanPeran')
                    ? $this->penugasanPeran->loadMissing(['peran', 'cakupan'])
                    : $this->penugasanPeran()->with(['peran', 'cakupan'])->get(),
                'khusus' => $this->hakKhusus(),
            ];
        }

        return $this->memoPeran;
    }

    public static function lupakanPeran(): void
    {
        self::$versiPeran++;
    }

    /**
     * Peran yang dipilih untuk sesi web ini (id penugasan_peran), atau null bila belum memilih.
     */
    public function penugasanSesi(): ?int
    {
        $request = request();

        return $request->hasSession() ? $request->session()->get('penugasan_aktif') : null;
    }

    /** Penugasan yang dipilih untuk sesi ini bila masih berlaku; null = belum memilih, semua peran berlaku sekaligus. */
    public function penugasanDipakai(): ?PenugasanPeran
    {
        return $this->penugasanAktif()->firstWhere('id', $this->penugasanSesi());
    }

    /**
     * Peran aktif milik pengguna beserta satuan cakupan dan haknya. Bila sesi web sudah memilih satu
     * peran, hanya peran itu yang dipakai; tanpa pilihan (termasuk API), semua peran berlaku.
     *
     * @return Collection<int, object{id: int, peran: PeranKode, kode: string, nama: string, cakupan: Satuan, hak: list<string>}>
     */
    public function perananAktif(): Collection
    {
        $tugas = $this->penugasanAktif();
        $dipilih = $this->penugasanSesi();

        if ($tugas->contains('id', $dipilih)) {
            $tugas = $tugas->where('id', $dipilih)->values();
        }

        return $this->uraikan($tugas);
    }

    /** Seperti perananAktif(), tanpa memperhatikan peran sesi. Dipakai untuk memeriksa akun orang lain. */
    public function semuaPeranan(): Collection
    {
        return $this->uraikan($this->penugasanAktif());
    }

    private function uraikan(Collection $tugas): Collection
    {
        $khusus = $this->memoPeran()['khusus'];

        return $tugas->toBase()->map(function (PenugasanPeran $item) use ($khusus) {
            $hak = $item->peran->daftarHak();

            if ($item->peran->dasar === PeranKode::Operator && $item->cakupan->jenis === 'polda') {
                $hak = array_values(array_diff($hak, [
                    Hak::MenuAlarm->value,
                    Hak::MenuSpkt->value,
                    Hak::IsuVerifikasi->value,
                ]));
                $hak = array_values(array_unique([...$hak,
                    Hak::TiketLihat->value,
                    Hak::TiketDisposisi->value,
                    Hak::TiketButuhInfo->value,
                    Hak::SatuanKelola->value,
                    Hak::MenuEskalasi->value,
                    Hak::EskalasiTindak->value,
                    Hak::HoaksKlarifikasi->value,
                    Hak::AduanDistribusi->value,
                ]));
            }

            // Super Admin punya semua hak. Akun tingkat Mabes punya semua hak aksi, tetapi menu dan halaman admin
            // mengikuti centang peran itu di matriks Hak akses (2 Des 2026). Pengecualian akun tidak mengurangi keduanya.
            if (self::setaraMabesPolri($item->peran->dasar, $item->cakupan->jenis)) {
                $semua = array_column(Hak::cases(), 'value');
                $hak = $item->peran->dasar === PeranKode::SuperAdmin ? $semua
                    : array_values(array_diff($semua, array_diff(array_filter($semua, self::ikutMatriks(...)), $hak)));
            } else {
                $hak = array_values(array_unique([...$hak, ...array_keys(array_filter($khusus))]));
                $hak = array_values(array_diff($hak, array_keys(array_filter($khusus, fn (bool $boleh) => ! $boleh))));
            }

            // Validasi (tutup, kembalikan, buka lagi) hak bawaan Polda. Mabes memvalidasi tiket Polda lewat TiketService::hakUntuk
            // (bukan hak akun), supaya Mabes tidak muncul sebagai pihak yang "mengembalikan tiket ke Mabes".
            // Dicek setelah pengecualian akun agar tidak bisa diberikan lagi di luar Polda.
            if ($item->peran->dasar !== PeranKode::SuperAdmin && $item->cakupan->jenis !== 'polda') {
                $hak = array_values(array_diff($hak, [Hak::TiketValidasi->value, Hak::TiketBuka->value]));
            }

            // Peran hanya-lihat (Kapolri): menu yang dicentang di matriks dan rekap, tanpa satu pun hak aksi.
            // Dicek paling akhir supaya hak setara Mabes dan pengecualian akun tidak mengembalikannya.
            if ($item->peran->hanya_lihat) {
                $hak = array_values(array_filter($item->peran->daftarHak(), fn (string $h) => str_starts_with($h, 'menu.') || $h === Hak::RekapLihat->value));
            }

            return (object) [
                'id' => $item->id,
                'peran' => $item->peran->dasar,
                'kode' => $item->peran->kode,
                'nama' => $item->peran->nama,
                'cakupan' => $item->cakupan,
                'hak' => $hak,
                'hanyaLihat' => (bool) $item->peran->hanya_lihat,
            ];
        });
    }

    /**
     * Pengecualian hak akun ini: hak => diizinkan (true) atau ditolak (false).
     *
     * @return array<string, bool>
     */
    public function hakKhusus(): array
    {
        return DB::table('pengguna_hak')->where('pengguna_id', $this->id)->orderBy('hak')
            ->pluck('diizinkan', 'hak')->map(fn ($nilai) => (bool) $nilai)->all();
    }

    /**
     * Semua hak yang berlaku sekarang, gabungan seluruh peran aktif.
     *
     * @return list<string>
     */
    public function daftarHak(): array
    {
        return $this->perananAktif()->flatMap(fn ($item) => $item->hak)->unique()->values()->all();
    }

    /**
     * Scrap Now dan Ambil data memakai kredit pengambilan data bersama: hanya Super Admin/Owner, atau akun yang diizinkan per akun.
     * Hak dari matriks peran tidak cukup. Super Admin/Owner tetap boleh walau akunnya diberi "Tidak" (pengecualian tidak mengurangi hak penuh).
     */
    public function bolehAmbilData(): bool
    {
        return $this->punyaPeran(PeranKode::SuperAdmin)
            || ($this->memoPeran()['khusus'][Hak::PengambilanManual->value] ?? false) === true;
    }

    public function punyaHak(Hak $hak): bool
    {
        if ($hak === Hak::PengambilanManual) {
            return $this->bolehAmbilData();
        }

        return in_array($hak->value, $this->daftarHak(), true);
    }

    /** Semua peran aktifnya hanya-lihat: tidak boleh membuat, mengubah, atau menghapus (TolakTulisHanyaLihat). */
    public function hanyaLihat(): bool
    {
        $peran = $this->perananAktif();

        return $peran->isNotEmpty() && $peran->every(fn ($item) => $item->hanyaLihat);
    }

    /** Penerima notifikasi scraping: Super Admin aktif selain peran Owner (Owner setara Super Admin, tetapi tanpa pemberitahuan pengambilan data). */
    public function penerimaNotifikasiPengambilan(): bool
    {
        return $this->semuaPeranan()->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin && $item->kode !== Peran::KODE_OWNER);
    }

    public function punyaPeran(PeranKode $peran): bool
    {
        return $this->perananAktif()->contains(fn ($item) => $item->peran === $peran);
    }

    /** Hak menu dan administrasi: untuk akun Mabes hanya ada bila dicentang di matriks. Akun dan Hak akses dijaga lewat punyaPeran(SuperAdmin). */
    private static function ikutMatriks(string $hak): bool
    {
        return str_starts_with($hak, 'menu.') || str_starts_with($hak, 'admin.') || $hak === Hak::SatuanKelola->value;
    }

    /** Akun Mabes (Command Center di satuan tingkat Mabes) punya semua hak kerja seperti Super Admin, tanpa fitur admin. */
    private static function setaraMabesPolri(PeranKode $dasar, string $jenisSatuan): bool
    {
        return $dasar === PeranKode::SuperAdmin
            || ($jenisSatuan === 'mabes' && $dasar === PeranKode::CommandCenter);
    }

    /** Semua peran mulai dari Ringkasan (7 Des 2026); /ringkasan tanpa syarat hak menu, jadi terbuka untuk semua akun. */
    public function halamanAwal(): string
    {
        return '/ringkasan';
    }

    public function operatorPolda(): bool
    {
        $peran = $this->perananAktif();

        return $peran->isNotEmpty() && $peran->every(fn ($item) =>
            $item->peran === PeranKode::Operator && $item->cakupan->jenis === 'polda');
    }
}
