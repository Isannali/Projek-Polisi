<?php

namespace App\Console\Commands;

use App\Enums\PeranKode;
use App\Models\PenugasanPeran;
use App\Models\Peran;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tahap Mabes–Polda: satu peran "Polda" (peran tambahan berdasar Supervisor, cakupan tingkat Polda) untuk semua akun Polda.
 * Membuat peran itu bila belum ada, lalu memindahkan penugasan bercakupan Polda selain Super Admin dan Command Center.
 * Aman diulang. Di produksi dijalankan lewat workflow peran-polda-produksi.yml, setelah DatabaseSeeder.
 */
class PeranPoldaCommand extends Command
{
    public const NAMA = 'Polda';

    protected $signature = 'ews:peran-polda {--jalankan : Simpan perubahan; tanpa opsi ini hanya menampilkan daftar}';

    protected $description = 'Buat peran Polda dan pindahkan akun tingkat Polda ke peran itu.';

    public function handle(AuditLogger $audit): int
    {
        $supervisor = Peran::where('kode', PeranKode::Supervisor->value)->first();
        if (! $supervisor) {
            $this->error('Peran bawaan belum ada. Jalankan DatabaseSeeder dulu.');

            return self::FAILURE;
        }

        $polda = Peran::where('nama', self::NAMA)->get()->first(fn (Peran $p) => ! $p->bawaan());
        $pindah = PenugasanPeran::query()
            ->whereHas('cakupan', fn ($q) => $q->where('jenis', 'polda'))
            ->whereHas('peran', fn ($q) => $q->whereNotIn('kode', [PeranKode::SuperAdmin->value, PeranKode::CommandCenter->value]))
            ->when($polda, fn ($q) => $q->where('peran_id', '!=', $polda->id))
            ->with(['pengguna:id,email', 'peran:id,kode,nama', 'cakupan:id,nama'])
            ->orderBy('id')->get();

        $db = DB::connection();
        $this->warn('Database tujuan: '.$db->getDriverName().' '.$db->getConfig('host').' / '.$db->getDatabaseName());
        $this->line($polda ? "Peran {$polda->nama} ({$polda->kode}) sudah ada." : 'Peran Polda akan dibuat dengan hak Supervisor saat ini.');
        if ($pindah->isEmpty()) {
            $this->info('Tidak ada akun Polda yang perlu dipindah.');
        } else {
            $this->table(['Akun', 'Peran sekarang', 'Cakupan'], $pindah->map(fn (PenugasanPeran $p) => [$p->pengguna->email, $p->peran->nama, $p->cakupan->nama]));
        }

        if ($polda && $pindah->isEmpty()) {
            return self::SUCCESS;
        }
        if (! $this->option('jalankan')) {
            $this->info('Belum ada yang diubah. Jalankan dengan --jalankan untuk menyimpan.');

            return self::SUCCESS;
        }

        $jumlah = DB::transaction(function () use ($audit, $supervisor, $polda, $pindah) {
            if (! $polda) {
                // Penomoran sama dengan HakAksesService::tambahPeran: kode C berikutnya.
                $nomor = Peran::where('kode', 'like', 'C%')->lockForUpdate()->pluck('kode')->map(fn (string $k) => (int) substr($k, 1))->max() + 1;
                // Tanpa Antrean alert: Polda bekerja dari tiket yang dikirim Mabes (2 Des 2026).
                $polda = Peran::create(['kode' => 'C'.$nomor, 'nama' => self::NAMA, 'dasar' => PeranKode::Supervisor,
                    'hak' => array_values(array_diff($supervisor->daftarHak(), [\App\Enums\Hak::MenuAlarm->value]))]);
                $audit->catat(null, 'hak.tambah_peran', 'peran', $polda->id, null, ['nama' => self::NAMA, 'dasar' => PeranKode::Supervisor->value]);
            }

            foreach ($pindah as $penugasan) {
                $sebelum = ['peran' => $penugasan->peran->kode, 'cakupan_satuan_id' => $penugasan->cakupan_satuan_id];
                $ganda = PenugasanPeran::where(['pengguna_id' => $penugasan->pengguna_id, 'peran_id' => $polda->id, 'cakupan_satuan_id' => $penugasan->cakupan_satuan_id])->exists();
                // Akun dengan dua peran lama di Polda yang sama cukup memegang satu penugasan Polda.
                $ganda ? $penugasan->delete() : $penugasan->update(['peran_id' => $polda->id]);
                $audit->catat(null, 'hak.pindah_peran', 'pengguna', $penugasan->pengguna_id, $sebelum, ['peran' => $polda->kode]);
            }

            return $pindah->count();
        });

        $this->info("Selesai: {$jumlah} penugasan dipindah ke peran ".self::NAMA.'.');

        return self::SUCCESS;
    }
}
