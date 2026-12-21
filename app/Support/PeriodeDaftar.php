<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Data partials.periode-pilih untuk halaman daftar (Tiket, Data Sentimen): pemilih periode di kanan atas berbentuk sama
 * dengan Ringkasan, ditambah Semua waktu sebagai bawaan. 7 hari, Bulan ini, dan Bulan lalu memakai ?rentang, Hari ini dan rentang
 * tanggal memakai ?dari&sampai (WIB). dari/sampai kiriman Ringkasan yang sama dengan salah satu pilihan tampil sebagai pilihan itu.
 */
final class PeriodeDaftar
{
    /** @param array<string, mixed> $kueri query string halaman sekarang */
    public static function untuk(string $aksi, array $kueri, ?string $rentang, ?string $dari, ?string $sampai): array
    {
        $kini = now('Asia/Jakarta');
        $tgl = fn (int $mundur) => $kini->copy()->subDays($mundur)->toDateString();
        $lain = Arr::except($kueri, ['rentang', 'dari', 'sampai', 'tanggal', 'periode', 'page']);
        $url = fn (array $q) => $aksi.(($teks = http_build_query($lain + $q)) !== '' ? '?'.$teks : '');
        $teksRentang = fn (Carbon $d, Carbon $s) => $d->isSameDay($s) ? $d->locale('id')->translatedFormat('j M Y')
            : ($d->isSameMonth($s) ? $d->format('j').'–'.$s->locale('id')->translatedFormat('j M Y')
                : $d->locale('id')->translatedFormat($d->year === $s->year ? 'j M' : 'j M Y').' – '.$s->locale('id')->translatedFormat('j M Y'));
        $detailHari = $kini->locale('id')->translatedFormat('l, j M Y').' · 00.00–'.$kini->format('H.i').' WIB';

        $pilihan = [
            ['kode' => 'semua', 'judul' => 'Semua waktu', 'detail' => 'Tanpa batas tanggal', 'url' => $url([])],
            ['kode' => 'hari', 'judul' => 'Hari ini', 'detail' => $detailHari, 'url' => $url(['dari' => $tgl(0), 'sampai' => $tgl(0)])],
            ['kode' => '7h', 'judul' => '7 hari terakhir', 'detail' => $teksRentang($kini->copy()->subDays(6), $kini), 'url' => $url(['rentang' => '7h'])],
            ['kode' => 'bulan', 'judul' => 'Bulan ini', 'detail' => $teksRentang($kini->copy()->startOfMonth(), $kini), 'url' => $url(['rentang' => 'bulan'])],
            ['kode' => 'bulan_lalu', 'judul' => 'Bulan lalu', 'detail' => $teksRentang($bulanLalu = $kini->copy()->startOfMonth()->subMonthNoOverflow(), $bulanLalu->copy()->endOfMonth()), 'url' => $url(['rentang' => 'bulan_lalu'])],
        ];
        $awalBulan = $kini->copy()->startOfMonth()->toDateString();
        $bulanLaluTgl = [$bulanLalu->toDateString(), $bulanLalu->copy()->endOfMonth()->toDateString()];

        $kode = match (true) {
            $dari !== null && $sampai === $tgl(0) && in_array($dari, [$tgl(0), $tgl(6), $awalBulan], true) => [$awalBulan => 'bulan', $tgl(6) => '7h', $tgl(0) => 'hari'][$dari],
            [$dari, $sampai] === $bulanLaluTgl => 'bulan_lalu',
            $dari !== null || $sampai !== null => 'rentang',
            default => $rentang ?? Rentang::SEMUA,
        };
        $pilih = collect($pilihan)->firstWhere('kode', $kode);
        $d = Carbon::parse($dari ?? $sampai ?? $tgl(6), 'Asia/Jakarta');
        $s = Carbon::parse($sampai ?? $dari ?? $tgl(0), 'Asia/Jakarta');
        [$judul, $detail] = match (true) {
            $pilih !== null => [$pilih['judul'], $pilih['detail']],
            $kode === 'rentang' => ['Rentang', $teksRentang($d, $s)],
            default => [Rentang::label($kode), Rentang::keterangan($kode)],
        };

        return [
            'periode' => $kode, 'label' => $kode === 'rentang' ? $teksRentang($d, $s) : $judul, 'judul' => $judul, 'detail' => $detail,
            'pilihan' => $pilihan, 'lain' => $lain, 'dari' => $d->toDateString(), 'sampai' => $s->toDateString(),
        ];
    }
}
