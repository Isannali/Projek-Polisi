<?php

namespace App\Console\Commands;

use App\Enums\Platform;
use App\Models\Pengguna;
use App\Notifications\KesehatanNotifikasi;
use App\Services\Ingesti\JadwalApify;
use App\Services\Ingesti\KendaliPengambilan;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Memeriksa pengambilan konten yang terlambat, antrean gagal, dan lonjakan galat aplikasi, lalu memberi tahu Super Admin.
 * Peringatan dikirim sekali per kejadian, dan pemulihan juga diberi tahu.
 */
class CekKesehatanCommand extends Command
{
    private const KUNCI_ALARM = 'ews.kesehatan.alarm';

    /** Waktu terakhir perintah ini jalan; /up menolak bila terlalu lama, tanda penjadwal mati. */
    public const KUNCI_DETAK = 'ews.kesehatan.detak';

    protected $signature = 'ews:cek-kesehatan';

    protected $description = 'Periksa pengambilan konten yang terlambat dan antrean gagal; beri tahu Super Admin.';

    public function handle(JadwalApify $jadwal): int
    {
        Cache::forever(self::KUNCI_DETAK, now()->toIso8601String());
        $masalah = $this->masalah($jadwal);
        $sedangAlarm = Cache::get(self::KUNCI_ALARM, false);

        if ($masalah && ! $sedangAlarm) {
            $this->kirim('Peringatan kesehatan SAS', $masalah);
            Cache::forever(self::KUNCI_ALARM, true);
        } elseif (! $masalah && $sedangAlarm) {
            $this->kirim('Kesehatan SAS pulih', ['Pengambilan konten dan antrean kembali normal.']);
            Cache::forget(self::KUNCI_ALARM);
        }

        if (! $masalah) {
            $this->info('Sehat.');

            return self::SUCCESS;
        }

        $this->warn(implode(' ', $masalah));

        return self::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function masalah(JadwalApify $jadwal): array
    {
        $masalah = [];
        $intervalMenit = config('ews.sumber.driver') === 'apify'
            ? $jadwal->intervalMenit()
            : (int) config('ews.interval_jam') * 60;
        // Minimal 2 jam, supaya alarm tidak muncul sebelum satu putaran penuh selesai.
        $batasJam = (int) ceil(max(120, 2 * $intervalMenit) / 60);
        $terakhir = Cache::get(IngestKontenCommand::KUNCI_HEARTBEAT);

        if (! $terakhir) {
            $masalah[] = 'Pengambilan konten belum pernah tercatat berhasil.';
        } elseif (Carbon::parse($terakhir)->lt(now()->subHours($batasJam))) {
            $masalah[] = "Pengambilan konten terakhir {$terakhir}, lebih dari {$batasJam} jam lalu.";
        }

        $gagal = DB::table('failed_jobs')->count();
        if ($gagal > 0) {
            $masalah[] = "Antrean gagal: {$gagal} job. Ulangi atau hapus dari failed_jobs.";
        }

        $galat = \App\Support\PencatatGalat::terkini();
        if ($galat['jumlah'] >= \App\Support\PencatatGalat::AMBANG_PER_JAM) {
            $masalah[] = "Aplikasi mencatat {$galat['jumlah']} galat dalam 2 jam terakhir.".($galat['contoh'] ? ' Terakhir: '.$galat['contoh'] : '');
        }

        // Platform tanpa konfigurasi sumber berstatus tidak_dikonfigurasi, bukan gagal, sehingga tidak memicu alarm.
        foreach (app(KendaliPengambilan::class)->statusSumber() as $kode => $status) {
            if ($status['status'] === 'gagal' && $status['gagal_berturut'] >= 3) {
                $nama = ['media_online' => 'Media online', 'facebook_group' => 'Grup Facebook'][$kode] ?? Platform::from($kode)->name;
                $sejak = $status['gagal_sejak']->timezone('Asia/Jakarta')->format('H.i');
                $masalah[] = "{$nama} gagal diambil {$status['gagal_berturut']}× berturut-turut sejak {$sejak} WIB."
                    .($status['galat'] ? ' Galat: '.$status['galat'] : '');
            }
        }

        return $masalah;
    }

    /**
     * @param  list<string>  $masalah
     */
    private function kirim(string $judul, array $masalah): void
    {
        $penerima = Pengguna::where('aktif', true)->get()
            ->filter(fn (Pengguna $pengguna) => $pengguna->penerimaNotifikasiPengambilan());

        foreach ($penerima as $pengguna) {
            $pengguna->notify(new KesehatanNotifikasi($judul, $masalah));
        }
    }
}
