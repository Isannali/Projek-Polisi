<?php

namespace App\Services\Ingesti;

use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Models\KataKunci;
use App\Models\Mention;
use Carbon\CarbonImmutable;

/**
 * Apakah tiap kata kunci benar-benar menghasilkan postingan dan alert dalam 7 hari terakhir.
 * Hubungan: kata_kunci <- isu.kata_kunci_id <- mention -> sumber_konten (satu alert per postingan,
 * jadi postingan yang cocok dengan beberapa kata dihitung ke kata yang pertama mendapatkannya).
 */
class KesehatanKataKunci
{
    /** @return array<int, array{postingan: int, alert: int, tidak_relevan: int, terakhir: ?CarbonImmutable, status: string, saran: ?string}> */
    public function semua(CarbonImmutable $sekarang): array
    {
        $cfg = config('ews.kesehatan_kata');
        $mulai = $sekarang->subDays((int) $cfg['hari']);

        $post = Mention::query()->join('isu', 'isu.id', '=', 'mention.isu_id')->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
            ->groupBy('isu.kata_kunci_id')
            ->selectRaw('isu.kata_kunci_id as id, count(distinct case when sumber_konten.diambil_pada >= ? then sumber_konten.id end) as postingan, max(sumber_konten.diambil_pada) as terakhir', [$mulai])
            ->get()->keyBy('id');

        $alert = Isu::query()->where('created_at', '>=', $mulai)->groupBy('kata_kunci_id')
            ->selectRaw('kata_kunci_id as id, count(*) as alert, sum(case when status_verifikasi = ? then 1 else 0 end) as tidak_relevan', [StatusVerifikasi::TidakRelevan->value])
            ->get()->keyBy('id');

        $baru = $sekarang->subHours((int) $cfg['jam_baru']);
        $hasil = [];
        foreach (KataKunci::query()->get(['id', 'aktif', 'inti', 'tema', 'created_at', 'diubah_pada']) as $k) {
            $p = (int) ($post[$k->id]->postingan ?? 0);
            $a = (int) ($alert[$k->id]->alert ?? 0);
            $t = (int) ($alert[$k->id]->tidak_relevan ?? 0);
            $terakhir = isset($post[$k->id]->terakhir) ? CarbonImmutable::parse($post[$k->id]->terakhir, 'UTC') : null;

            [$status, $saran] = match (true) {
                // Kata inti dan kata tema jadwal tetap dicari walau tidak aktif.
                ! $k->aktif && ! $k->inti && $k->tema === null => ['nonaktif', null],
                ($k->diubah_pada ?? $k->created_at)?->gte($baru) => ['baru', 'Tunggu putaran pengambilan berikutnya.'],
                $a >= (int) $cfg['minimal_alert_berisik'] && $t / $a >= (float) $cfg['batas_tidak_relevan'] => ['berisik', 'Sebagian besar sentimen tidak relevan. Persempit kata atau nonaktifkan.'],
                $p > 0 => ['bekerja', null],
                default => ['sepi', 'Belum dapat postingan 7 hari. Cek ejaan atau pakai kata yang lebih umum.'],
            };

            $hasil[$k->id] = ['postingan' => $p, 'alert' => $a, 'tidak_relevan' => $t, 'terakhir' => $terakhir, 'status' => $status, 'saran' => $saran];
        }

        return $hasil;
    }
}
