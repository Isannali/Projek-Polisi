<?php

namespace App\Services\Konfigurasi;

use App\Models\ArsipKonten;
use App\Models\Pengguna;
use App\Models\SumberKonten;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

/**
 * Arsip manual konten media sosial yang melewati masa retensi: unduh per bulan (WIB), simpan di server
 * internal, baru hapus dari SAS. Tiket dan alert (isu) tidak pernah dihapus.
 */
class ArsipKontenService
{
    private const WIB = 'Asia/Jakarta';

    public function __construct(private readonly AuditLogger $audit, private readonly ParameterService $parameter) {}

    /** @return Collection<int, array<string, mixed>> bulan terlama lebih dulu */
    public function daftar(): Collection
    {
        $rekam = ArsipKonten::query()->get()->keyBy('periode');
        $tertua = SumberKonten::query()->min('diambil_pada');
        // Bulan yang sudah dihapus tidak punya postingan lagi; riwayatnya tetap tampil dari catatan arsip.
        $awalan = collect([
            $tertua ? CarbonImmutable::parse($tertua, 'UTC')->setTimezone(self::WIB)->startOfMonth() : null,
            $rekam->isNotEmpty() ? CarbonImmutable::createFromFormat('!Y-m', $rekam->keys()->min(), self::WIB) : null,
        ])->filter();
        if ($awalan->isEmpty()) {
            return collect();
        }
        $bulan = $awalan->min();
        $hasil = collect();

        while ($bulan->addMonth() <= $this->batas()) {
            $periode = $bulan->format('Y-m');
            [$awal, $akhir] = $this->rentang($bulan);
            $postingan = $this->konten($awal, $akhir)->count();
            $arsip = $rekam->get($periode);
            if ($postingan > 0 || $arsip) {
                $hasil->push([
                    'periode' => $periode,
                    'label' => $bulan->locale('id')->translatedFormat('F Y'),
                    'postingan' => $postingan,
                    'komentar' => $this->komentar($awal, $akhir)->count(),
                    'arsip' => $arsip,
                ]);
            }
            $bulan = $bulan->addMonth();
        }

        return $hasil;
    }

    /** Path ZIP sementara; pemanggil menghapusnya setelah dikirim. */
    public function buatZip(Pengguna $oleh, string $periode): string
    {
        [$bulan, $awal, $akhir] = $this->bulanLayak($periode);
        $jumlahPostingan = $this->konten($awal, $akhir)->count();
        // Bulan yang sudah dihapus boleh diarsipkan lagi bila ada data susulan (mis. tarikan historis).
        if ($jumlahPostingan === 0 && ArsipKonten::where('periode', $periode)->whereNotNull('dihapus_pada')->exists()) {
            throw new DomainException('Data bulan ini sudah dihapus dari SAS.');
        }

        $jumlahKomentar = $this->komentar($awal, $akhir)->count();
        $sekarang = now();
        $dir = sys_get_temp_dir().'/arsip-'.bin2hex(random_bytes(8));
        mkdir($dir);
        $zipPath = $dir.'.zip';

        try {
            $berkas = [
                'postingan.csv' => $this->tulisCsv($dir.'/postingan.csv', 'sumber_konten', fn () => $this->konten($awal, $akhir), 'sumber_konten.id'),
                'komentar.csv' => $this->tulisCsv($dir.'/komentar.csv', 'komentar_postingan', fn () => $this->komentar($awal, $akhir), 'komentar_postingan.id'),
                'metrik.csv' => $this->tulisCsv($dir.'/metrik.csv', 'metrik_postingan', fn () => DB::table('metrik_postingan')->whereIn('sumber_konten_id', $this->idKonten($awal, $akhir)), 'metrik_postingan.id'),
                'kaitan-alert.csv' => $this->tulisKaitan($dir.'/kaitan-alert.csv', $awal, $akhir),
            ];
            $bacaSaya = "Arsip SAS periode {$bulan->locale('id')->translatedFormat('F Y')} ({$periode})\n"
                .'Dibuat: '.$sekarang->copy()->setTimezone(self::WIB)->format('d-m-Y H:i')." WIB\n"
                ."Jumlah postingan: {$jumlahPostingan}\nJumlah komentar: {$jumlahKomentar}\n"
                ."Diunduh oleh: {$oleh->nama} ({$oleh->email})\n\n"
                ."Berkas ini memuat nama akun dan teks komentar. Simpan di server internal yang aman.\n"
                ."Teks yang diawali = + - @ diberi awalan ' agar tidak dijalankan Excel sebagai rumus.\n"
                ."Tiket dan sentimen tetap ada di SAS; hanya postingan, komentar, angka, dan kaitan sentimen bulan ini yang dihapus setelah Anda mengonfirmasi.\n";
            file_put_contents($dir.'/BACA-SAYA.txt', $bacaSaya);
            $berkas['BACA-SAYA.txt'] = $dir.'/BACA-SAYA.txt';

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
                throw new DomainException('Gagal membuat berkas arsip.');
            }
            foreach ($berkas as $nama => $path) {
                $zip->addFile($path, $nama);
            }
            $zip->close();
        } catch (\Throwable $e) {
            @unlink($zipPath);
            throw $e;
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $arsip = ArsipKonten::updateOrCreate(['periode' => $periode], [
            'jumlah_postingan' => $jumlahPostingan, 'jumlah_komentar' => $jumlahKomentar,
            'sha256' => hash_file('sha256', $zipPath), 'diunduh_pada' => $sekarang, 'diunduh_oleh' => $oleh->id,
            'dihapus_pada' => null, 'dihapus_oleh' => null,
        ]);
        $this->audit->catat($oleh, 'arsip.unduh', 'arsip_konten', $arsip->id, null, ['periode' => $periode, 'postingan' => $jumlahPostingan, 'komentar' => $jumlahKomentar]);

        return $zipPath;
    }

    /** @return array{postingan: int, komentar: int, label: string} */
    public function hapus(Pengguna $oleh, string $periode): array
    {
        [$bulan, $awal, $akhir] = $this->bulanLayak($periode);
        $arsip = ArsipKonten::where('periode', $periode)->first();
        if (! $arsip?->diunduh_pada || $arsip->dihapus_pada) {
            throw new DomainException($arsip?->dihapus_pada ? 'Data bulan ini sudah dihapus dari SAS.' : 'Unduh arsip bulan ini dulu sebelum menghapus.');
        }
        if ($this->konten($awal, $akhir)->count() !== (int) $arsip->jumlah_postingan) {
            throw new DomainException('Data bulan ini berubah sejak diunduh. Unduh ulang arsipnya sebelum menghapus.');
        }

        $komentar = $this->komentar($awal, $akhir)->count();
        DB::transaction(function () use ($awal, $akhir, $arsip, $oleh) {
            $id = fn () => $this->idKonten($awal, $akhir);
            // Eksplisit lewat subquery, tidak mengandalkan cascade dan tanpa daftar id (batas parameter Postgres).
            DB::table('komentar_postingan')->whereIn('sumber_konten_id', $id())->delete();
            DB::table('metrik_postingan')->whereIn('sumber_konten_id', $id())->delete();
            DB::table('mention')->whereIn('sumber_konten_id', $id())->delete();
            $this->konten($awal, $akhir)->delete();
            $arsip->update(['dihapus_pada' => now(), 'dihapus_oleh' => $oleh->id]);
        });
        $this->audit->catat($oleh, 'arsip.hapus', 'arsip_konten', $arsip->id, null, ['periode' => $periode, 'postingan' => (int) $arsip->jumlah_postingan, 'komentar' => $komentar]);

        return ['postingan' => (int) $arsip->jumlah_postingan, 'komentar' => $komentar, 'label' => $bulan->locale('id')->translatedFormat('F Y')];
    }

    /** Hanya bulan WIB yang seluruhnya lebih tua dari masa retensi. */
    private function batas(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->subDays((int) $this->parameter->nilai('retensi_konten_hari'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable} bulan WIB, awal dan akhir (UTC) */
    private function bulanLayak(string $periode): array
    {
        $bulan = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)
            ? CarbonImmutable::createFromFormat('!Y-m', $periode, self::WIB) : null;
        if (! $bulan || $bulan->addMonth() > $this->batas()) {
            throw new DomainException('Bulan ini belum melewati masa simpan, jadi belum bisa diarsipkan.');
        }

        return [$bulan, ...$this->rentang($bulan)];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} [awal, akhir) dalam UTC */
    private function rentang(CarbonImmutable $bulanWib): array
    {
        return [$bulanWib->setTimezone('UTC'), $bulanWib->addMonth()->setTimezone('UTC')];
    }

    private function konten(CarbonImmutable $awal, CarbonImmutable $akhir): Builder
    {
        return DB::table('sumber_konten')->where('diambil_pada', '>=', $awal->format('Y-m-d H:i:s'))->where('diambil_pada', '<', $akhir->format('Y-m-d H:i:s'));
    }

    private function idKonten(CarbonImmutable $awal, CarbonImmutable $akhir): Builder
    {
        return $this->konten($awal, $akhir)->select('id');
    }

    private function komentar(CarbonImmutable $awal, CarbonImmutable $akhir): Builder
    {
        return DB::table('komentar_postingan')->whereIn('sumber_konten_id', $this->idKonten($awal, $akhir));
    }

    /** Tulis seluruh kolom tabel ke CSV UTF-8 ber-BOM, per potongan supaya memori tetap rata. */
    private function tulisCsv(string $path, string $tabel, \Closure $query, string $kolomId): string
    {
        $f = fopen($path, 'w');
        fwrite($f, "\xEF\xBB\xBF");
        $kolom = Schema::getColumnListing($tabel);
        fputcsv($f, $kolom);
        $query()->select("{$tabel}.*")->lazyById(1000, $kolomId, 'id')->each(function ($baris) use ($f, $kolom) {
            $baris = (array) $baris;
            fputcsv($f, array_map(fn ($k) => $this->aman($baris[$k] ?? null), $kolom));
        });
        fclose($f);

        return $path;
    }

    private function tulisKaitan(string $path, CarbonImmutable $awal, CarbonImmutable $akhir): string
    {
        $f = fopen($path, 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['mention_id', 'sumber_konten_id', 'isu_id', 'jenis', 'isu_ringkasan', 'isu_level', 'isu_status_verifikasi']);
        DB::table('mention')->join('isu', 'isu.id', '=', 'mention.isu_id')
            ->whereIn('mention.sumber_konten_id', $this->idKonten($awal, $akhir))
            ->select('mention.id', 'mention.sumber_konten_id', 'mention.isu_id', 'mention.jenis', 'isu.ringkasan', 'isu.level', 'isu.status_verifikasi')
            ->lazyById(1000, 'mention.id', 'id')
            ->each(fn ($b) => fputcsv($f, array_map($this->aman(...), [$b->id, $b->sumber_konten_id, $b->isu_id, $b->jenis, $b->ringkasan, $b->level, $b->status_verifikasi])));
        fclose($f);

        return $path;
    }

    /** Teks dari akun luar yang diawali = + - @ bisa dijalankan Excel sebagai rumus; diberi awalan ' agar tetap teks. */
    private function aman(mixed $nilai): mixed
    {
        return is_string($nilai) && ! is_numeric($nilai) && preg_match('/^[=+\-@\t\r]/', $nilai) ? "'".$nilai : $nilai;
    }
}
