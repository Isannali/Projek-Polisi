<?php

namespace App\Services\Ingesti;

use App\Models\PengambilanLog;
use Illuminate\Support\Carbon;

/**
 * Kesehatan putaran pengambilan terjadwal, untuk pemantau dari luar (UptimeRobot, workflow pantau-produksi).
 *
 * Sehat bila putaran terjadwal terakhir yang benar-benar mengambil data (minimal satu run berhasil) belum terlalu lama,
 * dan beberapa putaran terakhir tidak gagal semua. Putaran yang hanya tertahan jatah kredit tidak dihitung sebagai
 * pengambilan, jadi "0 konten karena jatah habis" yang berlangsung lama juga terbaca sebagai masalah.
 *
 * Jawaban sengaja hanya berisi waktu dan kode alasan: tanpa pesan galat, kata kunci, angka kredit, atau isi konten.
 */
class KesehatanPengambilan
{
    /** Putaran gagal berturut-turut yang langsung dianggap masalah, tanpa menunggu ambang waktu. */
    public const GAGAL_BERUNTUN = 2;

    /** Kelonggaran di atas satu interval jadwal: putaran bisa berjalan sampai 35 menit dan scheduler bisa telat. */
    private const KELONGGARAN_MENIT = 45;

    private const PEMICU = ['terjadwal', 'rutin'];

    public function __construct(private JadwalApify $jadwal, private KendaliPengambilan $kendali) {}

    /**
     * @return array{sehat: bool, status: string, alasan: ?string, terakhir_berhasil: ?string, menit_sejak_berhasil: ?int,
     *     batas_menit: int, gagal_beruntun: int, putaran_terakhir: ?array{mulai: string, status: string}}
     */
    public function periksa(): array
    {
        $batasMenit = $this->batasMenit();
        $selesai = PengambilanLog::query()->whereIn('pemicu', self::PEMICU)->whereIn('status', ['berhasil', 'sebagian', 'gagal'])
            ->latest('id')->limit(24)->get(['id', 'mulai', 'selesai', 'status', 'per_platform']);

        $berhasil = $selesai->first(fn (PengambilanLog $log) => $log->status !== 'gagal'
            && array_sum(array_column($log->per_platform ?? [], 'berhasil')) > 0);
        $waktuBerhasil = $berhasil ? ($berhasil->selesai ?? $berhasil->mulai) : null;
        $menit = $waktuBerhasil ? (int) floor($waktuBerhasil->diffInMinutes(now(), true)) : null;

        $gagalBeruntun = 0;
        foreach ($selesai as $log) {
            if ($log->status !== 'gagal') {
                break;
            }
            $gagalBeruntun++;
        }

        $terakhir = $selesai->first();
        $hasil = [
            'terakhir_berhasil' => $waktuBerhasil?->toIso8601String(),
            'menit_sejak_berhasil' => $menit,
            'batas_menit' => $batasMenit,
            'gagal_beruntun' => $gagalBeruntun,
            'putaran_terakhir' => $terakhir ? ['mulai' => $terakhir->mulai->toIso8601String(), 'status' => $terakhir->status] : null,
        ];

        if ($this->kendali->dijedaSampai()) {
            return ['sehat' => true, 'status' => 'dijeda', 'alasan' => null] + $hasil;
        }

        $alasan = match (true) {
            $gagalBeruntun >= self::GAGAL_BERUNTUN => 'putaran_gagal_beruntun',
            $menit === null => 'belum_ada_putaran_berhasil',
            $menit <= $batasMenit => null,
            $terakhir?->status !== 'gagal' && $terakhir?->hanyaKuota() => 'hanya_tertahan_jatah',
            default => 'pengambilan_terlambat',
        };

        return ['sehat' => $alasan === null, 'status' => $alasan === null ? 'sehat' : 'bermasalah', 'alasan' => $alasan] + $hasil;
    }

    /** Dua interval jadwal ditambah kelonggaran: satu putaran boleh terlewat, dua berturut-turut tidak. */
    public function batasMenit(): int
    {
        $interval = config('ews.sumber.driver') === 'apify' ? $this->jadwal->intervalMenit() : (int) config('ews.interval_jam') * 60;

        return 2 * max(60, $interval) + self::KELONGGARAN_MENIT;
    }
}
