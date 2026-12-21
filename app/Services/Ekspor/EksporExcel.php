<?php

namespace App\Services\Ekspor;

use App\Models\Pengguna;
use App\Services\Tiket\PoinRespons;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Ekspor data dalam cakupan pengguna ke berkas Excel. Batas baris per berkas dijaga supaya
 * memori server aman.
 */
class EksporExcel
{
    public const BATAS_BARIS = 5000;

    public function __construct(private readonly CakupanTiket $cakupan) {}

    public function tiket(Pengguna $pengguna, ?Builder $query = null): string
    {
        $lembar = new Spreadsheet;
        $sheet = $lembar->getActiveSheet();
        $sheet->setTitle('Tiket');

        $sheet->fromArray(['Nomor', 'Ringkasan', 'Satuan', 'Status', 'Urgensi', 'Batas respons', 'Ditutup', 'Poin respons', 'Durasi pengerjaan (menit)', 'Link pemantauan'], null, 'A1');

        $baris = 2;

        $dibaca = PoinRespons::denganLog(PoinRespons::denganPenugasan(($query ?? $this->cakupan->tiket($pengguna)->orderBy('id'))->with('satuanTujuan:id,nama')))
            ->limit(static::BATAS_BARIS + 1)->get();
        $terpotong = $dibaca->count() > static::BATAS_BARIS;
        $poin = app(PoinRespons::class);

        $dibaca->take(static::BATAS_BARIS)
            ->each(function ($tiket) use ($sheet, &$baris, $poin) {
                $tautan = url('/tiket/'.$tiket->id);
                $sheet->fromArray([
                    $tiket->nomor,
                    $tiket->ringkasan,
                    $tiket->satuanTujuan->nama,
                    $tiket->status->label(),
                    ucfirst($tiket->tingkat_urgensi),
                    $tiket->sla_batas_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i'),
                    $tiket->ditutup_pada?->timezone('Asia/Jakarta')->format('Y-m-d H:i'),
                    $tiket->poin_respons,
                    $tiket->ditutup_pada ? intdiv($poin->durasiDetik($tiket), 60) : null, // sama dengan KPI: ditugaskan sampai ditutup
                    $tautan,
                ], null, 'A'.$baris);
                $sheet->getCell('J'.$baris)->getHyperlink()->setUrl($tautan);
                $baris++;
            });

        if ($terpotong) {
            $sheet->setCellValue('A'.$baris, 'Ekspor dibatasi '.number_format(static::BATAS_BARIS, 0, ',', '.').' baris. Persempit filter untuk mengambil data sisanya.');
            $baris++;
        }

        foreach (['A' => 26, 'B' => 56, 'C' => 30, 'D' => 22, 'E' => 14, 'F' => 22, 'G' => 22, 'H' => 17, 'I' => 27, 'J' => 52] as $kolom => $lebar) {
            $sheet->getColumnDimension($kolom)->setWidth($lebar);
        }
        $sheet->getStyle('A1:J1')->getFont()->setBold(true);
        $sheet->getStyle('A1:J1')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:J'.max(1, $baris - 1 - ($terpotong ? 1 : 0)));

        return $this->tulis($lembar);
    }

    public function isu(Pengguna $pengguna, ?Builder $query = null): string
    {
        $lembar = new Spreadsheet;
        $sheet = $lembar->getActiveSheet();
        $sheet->setTitle('Isu');

        $sheet->fromArray(['Topik', 'Kata kunci', 'Ringkasan', 'Level', 'Skor Potensi Viral', 'Verifikasi', 'Lonjakan', 'Positif', 'Netral', 'Negatif', 'Tautan postingan'], null, 'A1');

        $baris = 2;

        $dibaca = ($query ?? $this->cakupan->isu($pengguna)->orderByDesc('skor'))->with(['kataKunci:id,kata,topik',
            // Topik dihitung dari postingan tiap isu; dimuat sekaligus (dua kolom saja) supaya tidak satu kueri per baris.
            'sumberLevel' => fn ($q) => $q->select('sumber_konten.id', 'sumber_konten.topik')])->limit(static::BATAS_BARIS + 1)->get();
        $terpotong = $dibaca->count() > static::BATAS_BARIS;

        // Tautan postingan teramai tiap isu, diambil sebagai teks saja: memuat model postingan untuk ribuan isu menghabiskan memori.
        $tautanIsu = [];
        foreach ($dibaca->take(static::BATAS_BARIS)->pluck('id')->chunk(1000) as $idIsu) {
            // Urut engagement naik: postingan teramai menimpa yang lain pada kunci isu yang sama.
            $tautanIsu += \Illuminate\Support\Facades\DB::table('mention')->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
                ->whereIn('mention.isu_id', $idIsu)->orderBy('sumber_konten.engagement')->pluck('sumber_konten.tautan', 'mention.isu_id')->all();
        }

        $dibaca->take(static::BATAS_BARIS)
            ->each(function ($isu) use ($sheet, &$baris, $tautanIsu) {
                $sentimen = $isu->faktor['sentimen'] ?? ['positif' => 0, 'netral' => 0, 'negatif' => 0];
                $sheet->fromArray([
                    $isu->topik(),
                    $isu->kataKunci?->kata,
                    $isu->ringkasan,
                    $isu->level->label(),
                    $isu->skor,
                    $isu->status_verifikasi->label(),
                    $isu->anomali_pada ? 'Ya' : 'Tidak',
                    $sentimen['positif'],
                    $sentimen['netral'],
                    $sentimen['negatif'],
                    // Tautan yang tidak sah dikosongkan.
                    $tautan = (new \App\Models\SumberKonten)->forceFill(['tautan' => $tautanIsu[$isu->id] ?? null])->tautanPublik() ?? '',
                ], null, 'A'.$baris);
                if ($tautan !== '') {
                    $sheet->getCell('K'.$baris)->getHyperlink()->setUrl($tautan);
                }
                $baris++;
            });

        if ($terpotong) {
            $sheet->setCellValue('A'.$baris, 'Ekspor dibatasi '.number_format(static::BATAS_BARIS, 0, ',', '.').' baris. Persempit filter untuk mengambil data sisanya.');
        }

        return $this->tulis($lembar);
    }

    public function penanganan(array $hasil): string
    {
        $lembar = new Spreadsheet;
        $sheet = $lembar->getActiveSheet();
        $sheet->setTitle('Rekap penanganan');

        $sheet->setCellValue('A1', $hasil['judul']);
        $sheet->setCellValue('A2', $hasil['filter_teks'] !== '' ? $hasil['filter_teks'] : 'Semua data');
        $sheet->fromArray(['Waktu', 'Wilayah', 'Platform', 'Akun', 'Judul', 'Isi', 'Level', 'Uraian hasil pemantauan', 'Status', 'Sudah ditangani', 'Nomor tiket', 'Tautan postingan', 'Tautan komentar', 'Tautan screenshot', 'Jumlah screenshot'], null, 'A4');
        $sheet->getStyle('A4:O4')->getFont()->setBold(true);
        $sheet->freezePane('A5');
        foreach (['E' => 45, 'F' => 45, 'H' => 45] as $kolom => $lebar) {
            $sheet->getColumnDimension($kolom)->setWidth($lebar);
        }
        foreach (['A', 'B', 'C', 'D', 'G', 'I', 'J', 'K', 'L', 'M', 'N', 'O'] as $kolom) {
            $sheet->getColumnDimension($kolom)->setWidth(in_array($kolom, ['L', 'M', 'N'], true) ? 28 : 18);
        }

        $baris = 5;
        foreach ($hasil['baris'] as $b) {
            $sheet->fromArray([
                $b['waktu']->format('Y-m-d H:i'), $b['wilayah'], $b['platform'], $b['akun'], $b['judul'], $b['isi'],
                $b['level']->label(), $b['uraian'], $b['status'], $b['sudah'] ? 'Ya' : 'Tidak', $b['tiket_nomor'] ?? '',
                $b['tautan_postingan'] ?? '', $b['tautan_komentar'] ?? '', $b['screenshot_url'] ?? '', $b['jumlah_screenshot'],
            ], null, 'A'.$baris);
            foreach (['L' => 'tautan_postingan', 'M' => 'tautan_komentar', 'N' => 'screenshot_url'] as $kolom => $kunci) {
                if (! empty($b[$kunci])) {
                    $sheet->getCell($kolom.$baris)->getHyperlink()->setUrl($b[$kunci]);
                }
            }
            $baris++;
        }

        if ($hasil['terpotong']) {
            $sheet->setCellValue('A'.$baris, 'Ekspor dibatasi '.number_format(static::BATAS_BARIS, 0, ',', '.').' baris. Persempit filter untuk mengambil data sisanya.');
            $baris++;
        }

        $r = $hasil['ringkasan'];
        $baris++;
        foreach ([
            'Total' => $r['total'], 'Kritis' => $r['per_level']['kritis'], 'Tinggi' => $r['per_level']['tinggi'],
            'Sedang' => $r['per_level']['sedang'], 'Rendah' => $r['per_level']['rendah'], 'Sudah' => $r['sudah'], 'Belum' => $r['belum'],
        ] as $nama => $nilai) {
            $sheet->fromArray([$nama, $nilai], null, 'A'.$baris++);
        }

        return $this->tulis($lembar);
    }

    private function tulis(Spreadsheet $lembar): string
    {
        $tulis = new Xlsx($lembar);
        $berkas = tempnam(sys_get_temp_dir(), 'senlert-xlsx-');
        $tulis->save($berkas);
        $isi = file_get_contents($berkas);
        unlink($berkas);

        return $isi;
    }
}
