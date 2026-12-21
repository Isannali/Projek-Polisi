<?php

namespace App\Services\Audit;

use App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Setiap buat/ubah/hapus lewat Eloquent oleh pengguna yang sedang masuk tercatat di audit_log (menu Log, Super Admin).
 * Tulisan mesin tidak ikut: jadwal dan antrean tidak punya pengguna, ingest di dalam permintaan dibungkus tanpa().
 * Penulisan massal (query builder, Model::where()->update()) tidak memicu peristiwa model. Jalur massal oleh pengguna (tiket,
 * arsip, akun, hak akses, disposisi) sudah mencatat sendiri lewat AuditLogger::catat(); jalur massal baru perlu melakukan hal sama.
 */
final class AuditOtomatis
{
    /** Catatan riwayat sendiri, turunan mesin, atau rahasia. */
    private const LEWATI = [
        Models\AuditLog::class, Models\TiketStatusLog::class, Models\IsuStatusRiwayat::class, Models\IsuLevelRiwayat::class,
        Models\KataKunciRiwayat::class, Models\KpiLedger::class, Models\PengambilanLog::class, Models\MetrikPostingan::class,
        Models\KodeVerifikasi::class, Models\PushLangganan::class, DatabaseNotification::class,
        // last_used_at diperbarui di setiap permintaan API aplikasi Android.
        \Laravel\Sanctum\PersonalAccessToken::class,
    ];

    /** Kolom yang tidak disimpan: rahasia dan pencatat login. */
    private const BUANG = ['password', 'remember_token', 'gagal_login', 'terkunci_sampai'];

    private static bool $jeda = false;

    public static function daftarkan(): void
    {
        foreach (['created' => 'data.buat', 'updated' => 'data.ubah', 'deleted' => 'data.hapus'] as $peristiwa => $aksi) {
            Event::listen("eloquent.$peristiwa: *", fn (string $nama, array $data) => self::catat($aksi, $data[0]));
        }
    }

    /** Jalankan tanpa pencatatan otomatis, untuk pekerjaan mesin yang berjalan di dalam permintaan pengguna. */
    public static function tanpa(callable $kerja): mixed
    {
        $semula = self::$jeda;
        self::$jeda = true;
        try {
            return $kerja();
        } finally {
            self::$jeda = $semula;
        }
    }

    private static function catat(string $aksi, Model $model): void
    {
        $pelaku = auth()->user();
        if (self::$jeda || ! $pelaku instanceof Models\Pengguna || in_array($model::class, self::LEWATI, true)) {
            return;
        }

        $buang = array_flip(array_filter([...self::BUANG, ...$model->getHidden(), $model->getCreatedAtColumn(), $model->getUpdatedAtColumn()]));
        // Nilai kunci rahasia (token, kunci API, sandi) disamarkan; juga baris pengaturan yang kuncinya rahasia.
        $rahasia = fn (string $nama) => (bool) preg_match('/sandi|password|token|secret|rahasia|api_?key/i', $nama);
        $semuaRahasia = $rahasia((string) $model->getAttribute('kunci'));
        $bersih = fn (array $isi) => collect(array_diff_key($isi, $buang))->map(fn ($nilai, $kolom) => match (true) {
            $nilai !== null && (($semuaRahasia && $kolom !== 'kunci') || $rahasia($kolom)) => '••••',
            // JSON yang memuat kunci rahasia, mis. pengaturan ai.klasifikasi {"api_key": "<terenkripsi>"}.
            is_string($nilai) && preg_match('/"[^"]*(sandi|password|token|secret|rahasia|api_?key)[^"]*"\s*:/i', $nilai) => '••••',
            is_string($nilai) => Str::limit($nilai, 300),
            default => $nilai,
        })->all();
        $sesudah = $bersih(match ($aksi) { 'data.buat' => $model->getAttributes(), 'data.ubah' => $model->getChanges(), default => [] });
        // Peristiwa updated datang sebelum syncOriginal(), jadi nilai mentah aslinya masih nilai lama.
        $sebelum = $bersih(match ($aksi) { 'data.ubah' => array_intersect_key($model->getRawOriginal(), $sesudah), 'data.hapus' => $model->getAttributes(), default => [] });
        if ($aksi === 'data.ubah' && $sesudah === []) {
            return;
        }

        $id = $model->getKey();
        app(AuditLogger::class)->catat($pelaku, $aksi, Str::limit($model->getTable(), 60, ''), is_numeric($id) ? (int) $id : null,
            $sebelum ?: null, $sesudah ?: null);
    }
}
