<?php

namespace App\Support;

use App\Enums\Hak;
use App\Enums\StatusTiket;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\Tiket;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Isi pesan WhatsApp yang dikirim manual dari SAS (WhatsApp terbuka dengan teks terisi, pengguna menekan kirim).
 * Format WhatsApp: *tebal*. Jam mengikuti zona waktu pengguna yang sedang masuk, WIB bila belum masuk.
 */
class PesanWa
{
    /** Penanda isi komentar yang diganti di peramban saat pengguna selesai mengetik. */
    public const PENANDA_ISI = '[[ISI_KOMENTAR]]';

    public static function waktu(?CarbonInterface $waktu): string
    {
        return $waktu
            ? $waktu->copy()->timezone(Zona::nama())->locale('id')->translatedFormat('D, d M Y H.i').' '.Zona::label()
            : '-';
    }

    /** Batas respons untuk pesan; respon yang dijeda tidak punya tenggat, jadi tampil sisa waktunya. */
    private static function batas(Tiket $tiket): string
    {
        return $tiket->labelJeda() ?? self::waktu($tiket->sla_batas_at);
    }

    public static function tautan(?string $nomor, string $pesan): string
    {
        return 'https://wa.me/'.($nomor ?? '').'?text='.rawurlencode($pesan);
    }

    /**
     * Nomor WA satuan tujuan tiket (dari Master Data), hanya bila pengirim berada di luar satuan itu,
     * misalnya Command Center Mabes ke Polda. Pengirim di dalam satuan tujuan memilih kontak sendiri.
     */
    public static function nomorTujuan(Tiket $tiket, Pengguna $pengirim): ?string
    {
        $tujuan = $tiket->satuanTujuan;
        $cakupan = $pengirim->perananAktif()->first()?->cakupan;

        if (! $tujuan || ($cakupan && str_starts_with((string) $cakupan->path, (string) $tujuan->path))) {
            return null;
        }

        return $tujuan->nomorWa();
    }

    /** 1. Tiket baru: Command Center meneruskan tiket ke satuan tujuan. */
    public static function tiketBaru(Tiket $tiket): string
    {
        $baris = [
            "*[SAS] TIKET BARU {$tiket->nomor}*",
            '',
            'Yth. Pimpinan dan Piket SPKT '.$tiket->satuanTujuan->nama.',',
            '',
            'Command Center Mabes Polri meneruskan tiket peringatan dini berikut untuk segera ditindaklanjuti:',
            '',
            'Data          : '.$tiket->ringkasan,
            'Urgensi       : '.Str::ucfirst((string) $tiket->tingkat_urgensi),
        ];
        if (filled($tiket->wilayah_teks)) {
            $baris[] = 'Wilayah       : '.$tiket->wilayah_teks;
        }
        array_push($baris,
            'Batas respons : '.self::batas($tiket),
            '',
            'Mohon cek kebenarannya, lalu laporkan hasil dan bukti penanganan lewat SAS:',
            url('/tiket/'.$tiket->id),
            '',
            'Terima kasih.',
            'Command Center SAS, Mabes Polri',
        );

        return implode("\n", $baris);
    }

    /** Ringkasan tiket untuk diteruskan (pimpinan, rekan): isu, level dan skor, status, dan tautan tiket. */
    public static function ringkasan(Tiket $tiket): string
    {
        $baris = [
            "*[SAS] RINGKASAN {$tiket->nomor}*",
            '',
            'Data          : '.$tiket->ringkasan,
        ];
        if ($tiket->isu) {
            $baris[] = 'Level sentimen   : '.$tiket->isu->level->label();
            $baris[] = 'Skor          : '.number_format((float) $tiket->isu->skor, 1, ',', '.');
        }
        array_push($baris,
            'Status        : '.$tiket->status->label(),
            'Satuan tujuan : '.$tiket->satuanTujuan->nama,
            'Batas respons : '.self::batas($tiket),
            '',
            'Lihat tiket:',
            url('/tiket/'.$tiket->id),
        );

        return implode("\n", $baris);
    }

    /** 2. Komentar atau arahan pada tiket. */
    public static function komentar(Tiket $tiket, Pengguna $dari, string $isi): string
    {
        $peran = $dari->perananAktif()->first();
        $asal = $peran ? $peran->nama.', '.$peran->cakupan->nama : (string) $dari->satuan?->nama;

        return implode("\n", [
            "*[SAS] {$tiket->nomor}* | Arahan baru",
            "Dari  : {$dari->nama} ({$asal})",
            'Data  : '.Str::limit($tiket->ringkasan, 120),
            'Batas : '.self::batas($tiket),
            '',
            '"'.trim($isi).'"',
            '',
            'Lihat dan tanggapi: '.url('/tiket/'.$tiket->id),
        ]);
    }

    /** 3. Link penanganan untuk PIC lapangan (tanpa akun). */
    public static function linkPenanganan(Tiket $tiket, string $penerima, ?string $instruksi, string $url, ?CarbonInterface $berlaku): string
    {
        return implode("\n", [
            '*[SAS] PENUGASAN PENANGANAN*',
            '',
            "Yth. {$penerima},",
            filled($instruksi) ? trim($instruksi) : 'Mohon segera tanggapi laporan berikut.',
            '',
            "Tiket       : {$tiket->nomor}, {$tiket->ringkasan}",
            'Batas respons : '.self::batas($tiket),
            '',
            "Buka tautan : {$url}",
            '',
            'Tautan ini rahasia, jangan diteruskan.'.($berlaku ? ' Tautan berlaku sampai '.self::waktu($berlaku).'.' : ''),
            'Setelah selesai, unggah foto atau video tindakan dan tautan publikasi lewat tautan di atas.',
        ]);
    }

    /** 4. Pengingat batas respons untuk tiket yang masih berjalan. */
    public static function pengingat(Tiket $tiket): string
    {
        $batas = $tiket->sla_batas_at;
        $sisa = $batas
            ? ($batas->isFuture()
                ? 'Sisa waktu '.$batas->locale('id')->diffForHumans(now(), ['parts' => 2, 'syntax' => CarbonInterface::DIFF_ABSOLUTE])
                : 'Sudah lewat '.$batas->locale('id')->diffForHumans(now(), ['parts' => 2, 'syntax' => CarbonInterface::DIFF_ABSOLUTE]))
            : null;

        return implode("\n", array_filter([
            "*[SAS] PENGINGAT {$tiket->nomor}*",
            '',
            'Yth. Pimpinan dan Piket SPKT '.$tiket->satuanTujuan->nama.',',
            '',
            'Tiket berikut belum selesai dan mendekati atau melewati batas respons:',
            '',
            'Data          : '.Str::limit($tiket->ringkasan, 120),
            'Status        : '.$tiket->status->label(),
            'Batas respons : '.self::waktu($batas).($sisa ? " ({$sisa})" : ''),
            '',
            'Mohon segera ajukan bukti penanganan lewat SAS:',
            url('/tiket/'.$tiket->id),
        ], fn ($baris) => $baris !== null));
    }

    /** 5. Tiket dikembalikan validator beserta alasannya. */
    public static function dikembalikan(Tiket $tiket): string
    {
        $alasan = $tiket->statusLog()->where('ke', StatusTiket::Dikembalikan->value)->latest('waktu')->latest('id')->value('catatan');

        return implode("\n", [
            "*[SAS] TIKET DIKEMBALIKAN {$tiket->nomor}*",
            '',
            'Yth. Pimpinan dan Piket SPKT '.$tiket->satuanTujuan->nama.',',
            '',
            'Hasil validasi: tiket belum bisa ditutup. Tiket dikembalikan untuk dilengkapi.',
            '',
            'Data             : '.Str::limit($tiket->ringkasan, 120),
            'Alasan pemeriksa : "'.trim((string) $alasan).'"',
            '',
            'Mohon lengkapi bukti sesuai catatan, lalu ajukan validasi ulang:',
            url('/tiket/'.$tiket->id),
        ]);
    }

    /** 6. Tiket selesai: penanganan sudah divalidasi dan ditutup. */
    public static function selesai(Tiket $tiket): string
    {
        return implode("\n", [
            "*[SAS] TIKET SELESAI {$tiket->nomor}*",
            '',
            'Yth. Pimpinan dan Piket SPKT '.$tiket->satuanTujuan->nama.',',
            '',
            'Penanganan tiket berikut sudah divalidasi dan ditutup:',
            '',
            'Data    : '.Str::limit($tiket->ringkasan, 120),
            'Ditutup : '.self::waktu($tiket->ditutup_pada),
            '',
            'Terima kasih atas respons dan penanganannya.',
            'Command Center SAS, Mabes Polri',
        ]);
    }

    /**
     * Tombol WhatsApp yang relevan untuk tiket ini, menurut status dan hak pengguna.
     *
     * @return list<array{label: string, pesan: string, tanpaNomor?: bool, nomor?: string}>
     */
    public static function tombol(Tiket $tiket, Pengguna $pengguna): array
    {
        // Akun hanya-lihat (Kapolri) tidak mengirim WhatsApp apa pun.
        if ($pengguna->hanyaLihat()) {
            return [];
        }
        $tujuan = $tiket->satuanTujuan->nama;
        $cakupanPengirim = $pengguna->perananAktif()->first()?->cakupan;
        $diSatuanTujuan = $cakupanPengirim
            && str_starts_with((string) $cakupanPengirim->path, (string) $tiket->satuanTujuan->path);
        $pembuat = $pengguna->punyaHak(Hak::TiketBuat);
        $validator = $pengguna->punyaHak(Hak::TiketValidasi);
        $pengingat = $pembuat || $pengguna->punyaHak(Hak::EskalasiTindak);
        $tombol = [];

        if (! $diSatuanTujuan && $pembuat && $tiket->status === StatusTiket::Terkirim) {
            $tombol[] = ['label' => 'Kirim instruksi ke '.($tiket->satuanTujuan->jenis === 'polda' ? 'Polda' : 'Polres').' melalui WhatsApp', 'pesan' => self::tiketBaru($tiket)];
        }

        $berjalan = [StatusTiket::Terkirim, StatusTiket::DalamPenanganan, StatusTiket::KonfirmasiLapangan, StatusTiket::Dikembalikan, StatusTiket::ButuhInfo];
        if (! $diSatuanTujuan && $pengingat && in_array($tiket->status, $berjalan, true) && $tiket->sla_batas_at) {
            $tombol[] = ['label' => 'Kirim pengingat batas respons lewat WhatsApp', 'pesan' => self::pengingat($tiket)];
        }

        if (! $diSatuanTujuan && ($pembuat || $validator) && $tiket->status === StatusTiket::Tertangani) {
            $tombol[] = ['label' => "Beri tahu {$tujuan}: tiket selesai", 'pesan' => self::selesai($tiket)];
        }

        // Ringkasan (tautan tiket + skor) ke pimpinan; akun Mabes dan Polda, semua status. Ke Polres lewat pilihan di kartu Tindakan lain.
        if (in_array($cakupanPengirim?->jenis, ['mabes', 'polda'], true)) {
            // Nomor pimpinan dari konfigurasi; tanpa nomor, tombol tidak dibuat supaya ringkasan tidak terkirim ke nomor yang salah.
            $pimpinan = Satuan::keNomorWa(config('services.wa_pimpinan.nomor'));
            if ($pimpinan !== null) {
                $tombol[] = ['label' => 'Kirim ringkasan ke Pak Arika', 'pesan' => self::ringkasan($tiket), 'nomor' => $pimpinan];
            }
        }

        return $tombol;
    }
}
