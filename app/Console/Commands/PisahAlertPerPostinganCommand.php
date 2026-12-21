<?php

namespace App\Console\Commands;

use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Services\Ingesti\IngestKonten;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Memecah alert lama (satu per kata kunci dan wilayah) menjadi satu alert per postingan. Alert dan tiket
 * tidak dihapus: postingan dengan engagement tertinggi tetap di alert asal beserta status dan tiketnya.
 * Postingan lain dipindah ke alert baru berstatus menunggu, atau dilepas bila sudah punya alert sendiri.
 */
class PisahAlertPerPostinganCommand extends Command
{
    protected $signature = 'ews:pisah-per-postingan {--jalankan : Simpan perubahan; tanpa opsi ini hanya menghitung}';

    protected $description = 'Pecah alert lama menjadi satu alert per postingan.';

    public function handle(IngestKonten $ingest): int
    {
        $lama = Isu::query()->has('mention', '>', 1);
        $jumlah = (clone $lama)->count();

        if (! $this->option('jalankan')) {
            $this->info("{$jumlah} alert berisi lebih dari satu postingan dapat dipecah. Jalankan dengan --jalankan untuk menyimpan.");

            return self::SUCCESS;
        }

        $baru = 0;

        foreach ($lama->pluck('id') as $id) {
            DB::transaction(function () use ($id, $ingest, &$baru) {
                $isu = Isu::query()->lockForUpdate()->findOrFail($id);
                $utama = $isu->sumber()->orderByDesc('engagement')->orderBy('sumber_konten.id')->firstOrFail();

                foreach ($isu->mention()->where('sumber_konten_id', '!=', $utama->id)->get() as $mention) {
                    // Postingan yang sudah punya alert lain tidak dibuatkan alert kedua.
                    $punyaAlert = Isu::query()->whereKeyNot($isu->id)->whereHas('mention', fn ($q) => $q->where('sumber_konten_id', $mention->sumber_konten_id))
                        ->has('mention', '=', 1)->exists();

                    if ($punyaAlert) {
                        $mention->delete();

                        continue;
                    }

                    $pecahan = $isu->replicate();
                    $pecahan->fill(['status_verifikasi' => StatusVerifikasi::Menunggu, 'anomali_pada' => null])
                        ->forceFill(['catatan_awal' => null, 'rekomendasi_awal' => null, 'alasan_tidak_relevan' => null, 'diverifikasi_oleh' => null, 'diverifikasi_pada' => null]);
                    $pecahan->save();
                    $mention->update(['isu_id' => $pecahan->id]);
                    $ingest->hitungUlang($pecahan, $isu->dihitung_pada ?? now());
                    $baru++;
                }

                $isu->anomali_pada = null;
                $ingest->hitungUlang($isu, $isu->dihitung_pada ?? now());
            });
        }

        // Level data negatif ditetapkan dari peringkat nasional, bukan oleh hitungUlang.
        app(\App\Services\Ews\LevelOtomatis::class)->terapkanPeringkat();

        $this->info("{$jumlah} alert lama dipecah; {$baru} alert baru dibuat.");

        return self::SUCCESS;
    }
}
