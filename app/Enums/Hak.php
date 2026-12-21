<?php

namespace App\Enums;

use App\Support\Menu;

/**
 * Daftar hak akses yang bisa diatur Super Admin per peran dan per akun. Bawaan mengikuti PRD
 * bagian 4. Super Admin selalu punya semua hak. Pengelolaan akun dan hak akses sengaja tidak ada
 * di daftar ini: hanya Super Admin, supaya hak tidak bisa dinaikkan sendiri.
 *
 * Hak tidak mengubah cakupan wilayah data; cakupan mengikuti peran dasar dan satuan penugasan.
 */
enum Hak: string
{
    case MenuPimpinan = 'menu.pimpinan';
    case MenuKapolri = 'menu.kapolri';
    case MenuAlarm = 'menu.alarm';
    case MenuPeta = 'menu.peta';
    case MenuIsu = 'menu.isu';
    case TiketLihat = 'menu.tiket';
    case MenuSpkt = 'menu.spkt';
    case MenuEskalasi = 'menu.eskalasi';
    case MenuKpi = 'menu.kpi';
    case MenuLaporan = 'menu.laporan';

    case IsuVerifikasi = 'isu.verifikasi';
    case IsuKoreksiSentimen = 'isu.koreksi_sentimen';
    case IsuNilaiSekarang = 'isu.nilai_sekarang';
    case PengambilanManual = 'ingest.scrap_now';

    case TiketBuat = 'tiket.buat';
    case TiketMulai = 'tiket.mulai';
    case TiketTeruskanPolres = 'tiket.teruskan_polres';
    case TiketKembalikan = 'tiket.kembalikan';
    case TiketDisposisi = 'tiket.disposisi';
    case TiketKonfirmasi = 'tiket.konfirmasi';
    case TiketHasilCek = 'tiket.hasil_cek';
    case TiketBukti = 'tiket.bukti';
    case TiketAjukan = 'tiket.ajukan';
    case TiketValidasi = 'tiket.validasi';
    case TiketBuka = 'tiket.buka';
    case TiketButuhInfo = 'tiket.butuh_info';
    case TiketTolak = 'tiket.tolak';
    case AduanKelola = 'aduan.kelola';
    case AduanDistribusi = 'aduan.distribusi';
    case TiketKomentar = 'tiket.komentar';
    case TiketKolaborasi = 'tiket.kolaborasi';

    case EskalasiTindak = 'eskalasi.tindak';
    case EskalasiAmbilAlih = 'eskalasi.ambil_alih';
    case HoaksKlarifikasi = 'hoaks.klarifikasi';
    case RekapLihat = 'rekap.lihat';
    case RekapSusun = 'rekap.susun';

    case AdminSatuan = 'admin.satuan';
    case SatuanKelola = 'satuan.kelola';
    case AdminBerita = 'admin.berita';
    case AdminKonfigurasi = 'admin.konfigurasi';
    case AdminParameter = 'admin.parameter';

    public function label(): string
    {
        return $this->rincian()[1];
    }

    public function grup(): string
    {
        return $this->rincian()[0];
    }

    /**
     * @return list<self>
     */
    public static function bawaan(PeranKode $peran): array
    {
        if ($peran === PeranKode::SuperAdmin) {
            return self::cases();
        }

        return array_values(array_filter(self::cases(), fn (self $hak) => in_array((int) substr($peran->value, 1), $hak->rincian()[2], true)));
    }

    /**
     * @return array{0: string, 1: string, 2: list<int>} grup, label, nomor peran R2–R10 yang punya hak ini secara bawaan
     */
    private function rincian(): array
    {
        $semua = [2, 3, 4, 5, 9, 10];
        $satuan = [3, 4, 5, 9, 10];
        $antrean = [3, 4, 5, 9, 10];
        // Polda (peran berdasar Supervisor, R4) tidak membuka Evaluasi dan Pimpinan (2 Des 2026).
        $evaluasi = [2, 3, 5, 9, 10];

        return match ($this) {
            // Mabes (R3) dan Polda (R4) tidak memakainya; Super Admin tetap punya semua hak.
            self::MenuPimpinan => ['Menu', Menu::label($this) ?? 'Pimpinan › Prioritas pimpinan (menu disembunyikan)', [9, 10]],
            // Tanpa peran bawaan: tersembunyi sampai Super Admin membukanya di menu Hak Akses.
            self::MenuKapolri => ['Menu', (Menu::label($this) ?? 'Pimpinan › Ringkasan nasional').' (tersembunyi sampai dibuka)', []],
            self::MenuAlarm => ['Menu', Menu::label($this), $semua],
            self::MenuPeta => ['Menu', Menu::label($this), $semua],
            // Tidak lagi punya tab sendiri: membuka daftar, ekspor Excel, dan PDF sumber data dari halaman Topik.
            self::MenuIsu => ['Menu', 'Ringkasan › Topik (daftar, Excel, dan PDF sumber data)', $semua],
            self::TiketLihat => ['Menu', Menu::label($this).' (lihat tiket dalam wilayah)', $satuan],
            self::MenuSpkt => ['Menu', Menu::label($this), $antrean],
            self::MenuEskalasi => ['Menu', Menu::label($this), $antrean],
            self::MenuKpi => ['Menu', Menu::label($this), $evaluasi],
            self::MenuLaporan => ['Menu', Menu::label($this), $evaluasi],
            self::IsuVerifikasi => ['Isu', 'Verifikasi data dan kirim peringatan dini', [2]],
            self::IsuKoreksiSentimen => ['Isu', 'Koreksi sentimen ke negatif (alasan wajib, tercatat)', [2, 3]],
            self::IsuNilaiSekarang => ['Isu', 'Nilai sekarang: menilai postingan yang belum dinilai hari ini (memakai token Autonomus)', [2, 3]],
            self::PengambilanManual => ['Pengambilan', 'Jalankan Scrap Now dan Ambil data (Super Admin dan Owner selalu; akun lain hanya bila diizinkan per akun)', [2, 3]],
            self::TiketBuat => ['Tiket', 'Buat dan kirim tiket', [3, 4]],
            self::TiketMulai => ['Tiket', 'Mulai penanganan', [4, 5]],
            // Hanya berlaku pada tiket yang sedang di Polda (TiketService::teruskanKePolres).
            self::TiketTeruskanPolres => ['Tiket', 'Teruskan ke Polres (Polda)', [4]],
            self::TiketKembalikan => ['Tiket', 'Tolak tiket bukan wilayah Polres dan kembalikan ke Polda', [4, 5]],
            self::TiketDisposisi => ['Tiket', 'Disposisi dan buat link penanganan', [4, 5]],
            self::TiketKonfirmasi => ['Tiket', 'Konfirmasi lapangan', []],
            self::TiketHasilCek => ['Tiket', 'Catat hasil cek Benar atau Hoaks', []],
            self::TiketBukti => ['Tiket', 'Unggah bukti penanganan', []],
            self::TiketAjukan => ['Tiket', 'Ajukan penutupan', []],
            // Validasi di Polda dan Mabes. Pengguna::perananAktif mencabutnya di bawah Polda.
            self::TiketValidasi => ['Tiket', 'Validasi (Polda): tutup atau kembalikan', [4]],
            self::TiketBuka => ['Tiket', 'Buka kembali tiket tertangani (Polda)', [4]],
            self::TiketButuhInfo => ['Tiket', 'Minta informasi tambahan dan lanjutkan penanganan', [3, 4, 5]],
            self::TiketTolak => ['Tiket', 'Tolak tiket atau tandai duplikat', [3, 4]],
            self::AduanKelola => ['Aduan', 'Antrean aduan kanal resmi: lengkapi dan tolak', [2, 3, 4]],
            self::AduanDistribusi => ['Aduan', 'Disposisikan aduan ke Polres', [3, 4]],
            self::TiketKomentar => ['Tiket', 'Tulis komentar', [4, 5]],
            self::TiketKolaborasi => ['Tiket', 'Tandai kolaborasi media', [4, 5]],
            self::EskalasiTindak => ['Eskalasi', 'Ingatkan, eskalasikan, perpanjang batas penanganan', [3, 4]],
            self::EskalasiAmbilAlih => ['Eskalasi', 'Ambil alih tiket', [3]],
            self::HoaksKlarifikasi => ['Klarifikasi', 'Klarifikasi hoaks dan e-flyer', [3, 4]],
            self::RekapLihat => ['Rekap', 'Lihat dan unduh rekap nasional (Pimpinan: hanya tingkat Mabes)', [2, 3, 10]],
            self::RekapSusun => ['Rekap', 'Susun rekap bulanan', [2]],
            self::AdminSatuan => ['Administrasi', 'Master Data satuan dan nomor WA Center (nasional)', []],
            self::SatuanKelola => ['Administrasi', 'Satuan bawahan, alamat, telepon, dan kontak bagian dalam wilayah', [4, 5]],
            self::AdminBerita => ['Administrasi', 'Berita', []],
            self::AdminKonfigurasi => ['Administrasi', 'Pengaturan, kata kunci, Autonomus, jadwal', []],
            self::AdminParameter => ['Administrasi', 'Setelan', []],
        };
    }
}
