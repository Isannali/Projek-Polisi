<?php

namespace App\Console\Commands;

use App\Enums\StatusVerifikasi;
use App\Models\Aduan;
use App\Notifications\TiketNotifikasi;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Mengosongkan seluruh tiket beserta catatan, bukti, poin KPI, rekap bulanan, dan notifikasinya, untuk memulai dari nol
 * setelah masa uji. Alert dan aduan tidak dihapus: keduanya kembali ke keadaan sebelum menjadi tiket.
 * Tidak bisa dibatalkan; cadangkan database dulu (infra/backup/backup.sh).
 */
class KosongkanTiketCommand extends Command
{
    /** Urutan hapus mengikuti kunci asing: anak dulu, tiket terakhir. */
    private const TABEL = [
        'klarifikasi_publikasi', 'klarifikasi_hoaks', 'tiket_eskalasi', 'tiket_perintah', 'kpi_ledger',
        'hasil_cek', 'tiket_bukti', 'tiket_komentar', 'tiket_status_log', 'tiket_disposisi', 'tiket', 'rekap_bulanan',
    ];

    protected $signature = 'ews:kosongkan-tiket {--jalankan : Hapus sungguhan; tanpa opsi ini hanya menghitung}';

    protected $description = 'Hapus semua tiket beserta catatan, bukti, dan poin KPI-nya.';

    public function handle(AuditLogger $audit): int
    {
        $db = DB::connection();
        $this->warn('Database tujuan: '.$db->getDriverName().' '.$db->getConfig('host').' / '.$db->getDatabaseName());

        $notifikasi = DB::table('notifications')->where('type', TiketNotifikasi::class);
        $isu = DB::table('isu')->where('status_verifikasi', StatusVerifikasi::Dikirim->value)
            ->whereIn('id', DB::table('tiket')->whereNotNull('isu_id')->select('isu_id'));
        $aduan = DB::table('aduan')->where('status', Aduan::STATUS_TIKET);
        $berkas = DB::table('tiket_bukti')->whereNotNull('berkas_path')->pluck('berkas_path')
            ->merge(DB::table('tiket')->whereNotNull('capture_path')->pluck('capture_path'))
            ->merge(DB::table('rekap_bulanan')->whereNotNull('berkas_path')->pluck('berkas_path'))
            ->unique()->values();

        $this->table(['Data', 'Jumlah'], [
            ...array_map(fn (string $t) => ["Hapus baris {$t}", DB::table($t)->count()], self::TABEL),
            ['Hapus notifikasi tiket', $notifikasi->count()],
            ['Hapus berkas (bukti, capture, PDF rekap)', $berkas->count()],
            ['Alert kembali ke antrean (menunggu)', $isu->count()],
            ['Aduan kembali ke status lengkap', $aduan->count()],
        ]);

        if (! $this->option('jalankan')) {
            $this->info('Belum ada yang dihapus. Jalankan dengan --jalankan untuk menghapus.');

            return self::SUCCESS;
        }
        if (! $this->confirm('Semua data di atas dihapus permanen dan tidak bisa dikembalikan. Lanjutkan?')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        $jumlah = DB::transaction(function () use ($audit, $notifikasi, $isu, $aduan) {
            $jumlah = DB::table('tiket')->count();
            // Dihitung sebelum tiket hilang: subquery isu bergantung pada tabel tiket.
            $isu->update(['status_verifikasi' => StatusVerifikasi::Menunggu->value, 'diverifikasi_oleh' => null, 'diverifikasi_pada' => null]);
            $aduan->update(['status' => Aduan::STATUS_LENGKAP, 'tiket_id' => null]);
            DB::table('wa_pesan')->whereNotNull('tiket_id')->update(['tiket_id' => null, 'dilekatkan_oleh' => null]);
            // Link turunan menunjuk link induk di tabel yang sama; dilepas dulu supaya bisa dihapus sekaligus.
            DB::table('tiket_disposisi')->update(['induk_id' => null]);
            // Lewat DB::table, bukan model: model tiket dan catatannya menolak dihapus.
            foreach (self::TABEL as $tabel) {
                DB::table($tabel)->delete();
            }
            $notifikasi->delete();
            $audit->catat(null, 'tiket.kosongkan', 'tiket', null, ['jumlah' => $jumlah], null);

            return $jumlah;
        });

        // Berkas dihapus setelah transaksi berhasil, supaya kegagalan database tidak meninggalkan tiket tanpa bukti.
        Storage::disk(config('filesystems.default'))->delete($berkas->all());

        $this->info("Selesai: {$jumlah} tiket dihapus, {$berkas->count()} berkas dihapus.");

        return self::SUCCESS;
    }
}
