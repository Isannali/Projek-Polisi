<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Hak yang ikut dihapus bersama langkah tiket tingkat Polres di dalam sistem. tiket.hasil_cek tetap dipakai Polda dan Mabes. */
    private const HAK_DIHAPUS = [
        'tiket.teruskan_piket', 'tiket.teruskan_polsek', 'tiket.fungsi', 'tiket.perintah',
        'tiket.tunjuk_pic', 'tiket.jadi_pic', 'tiket.konfirmasi',
    ];

    /**
     * Polres tidak punya akun: ia hanya menerima instruksi lewat link penanganan WhatsApp (7 Desember 2026).
     * Hapus peran R6, R7, R8, peran tambahan "Polres", dan peran tambahan berdasar R6–R8 (enum PeranKode tidak lagi
     * memuatnya, sehingga baris itu akan gagal dimuat). Akun tidak dihapus agar audit dan riwayat tiket tetap utuh;
     * akun yang tidak punya penugasan lagi dinonaktifkan. Aman dijalankan ulang.
     */
    public function up(): void
    {
        $peranId = DB::table('peran')
            ->whereIn('kode', ['R6', 'R7', 'R8'])
            ->orWhereIn('dasar', ['R6', 'R7', 'R8'])
            ->orWhere(fn ($q) => $q->where('nama', 'Polres')->where('kode', 'like', 'C%'))
            ->pluck('id')->all();

        $terdampak = $peranId
            ? DB::table('pengguna_peran')->whereIn('peran_id', $peranId)->pluck('pengguna_id')->unique()->values()->all()
            : [];

        if ($peranId) {
            DB::table('pengguna_peran')->whereIn('peran_id', $peranId)->delete();
        }

        $dinonaktifkan = [];
        foreach ($terdampak as $penggunaId) {
            if (! DB::table('pengguna_peran')->where('pengguna_id', $penggunaId)->exists()) {
                DB::table('pengguna')->where('id', $penggunaId)->update(['aktif' => false]);
                $dinonaktifkan[] = $penggunaId;
            }
        }

        if ($peranId) {
            DB::table('peran')->whereIn('id', $peranId)->delete();
        }

        $peranDibersihkan = 0;
        foreach (DB::table('peran')->whereNotNull('hak')->get(['id', 'hak']) as $peran) {
            $hak = json_decode((string) $peran->hak, true);
            if (! is_array($hak)) {
                continue;
            }
            $baru = array_values(array_diff($hak, self::HAK_DIHAPUS));
            if (count($baru) !== count($hak)) {
                DB::table('peran')->where('id', $peran->id)->update(['hak' => json_encode($baru)]);
                $peranDibersihkan++;
            }
        }

        $penggunaHak = DB::table('pengguna_hak')->whereIn('hak', self::HAK_DIHAPUS)->delete();

        if ($peranId || $peranDibersihkan || $penggunaHak) {
            DB::table('audit_log')->insert([
                'pengguna_id' => null,
                'aksi' => 'peran.hapus_polres',
                'entitas' => 'peran',
                'entitas_id' => null,
                'sebelum' => json_encode(['peran_id' => $peranId]),
                'sesudah' => json_encode([
                    'akun_dinonaktifkan' => $dinonaktifkan,
                    'peran_dibersihkan_hak' => $peranDibersihkan,
                    'hak_pengguna_dihapus' => $penggunaHak,
                    'hak_dihapus' => self::HAK_DIHAPUS,
                ]),
                'alamat_ip' => null,
                'waktu' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Penghapusan data tidak dapat dibatalkan.
    }
};
