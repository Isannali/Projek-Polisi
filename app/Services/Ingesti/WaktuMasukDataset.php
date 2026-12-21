<?php

namespace App\Services\Ingesti;

use App\Enums\Platform;
use App\Models\Isu;
use App\Models\Mention;
use App\Models\SumberKonten;
use Carbon\CarbonInterface;

/**
 * Waktu masuk (created_at) postingan dari dataset Apify = waktu run aslinya, bukan waktu impor. Tanpa ini data yang
 * dibangun ulang dari dataset 2–14 Des menumpuk di tanggal impor (QC 15 Des 2026). Hanya memundurkan, tidak pernah
 * memajukan, jadi urutan dan pengulangan dataset tidak mengubah hasil.
 */
class WaktuMasukDataset
{
    /**
     * @param  list<string>  $tautan  tautan item dataset (asli; versi baku dicocokkan juga)
     * @return array{cocok: int, postingan: int, alert: int}
     */
    public function selaraskan(Platform $platform, array $tautan, CarbonInterface $waktu, bool $simpan = true): array
    {
        $calon = collect($tautan)->filter()
            ->flatMap(fn (string $t) => $platform === Platform::MediaOnline ? [$t] : [$t, IngestKonten::bakukanTautan($t)])->unique();
        $cocok = collect();
        foreach ($calon->chunk(500) as $potong) {
            $cocok = $cocok->union(SumberKonten::query()->where('platform', $platform->value)->whereIn('tautan', $potong->values()->all())
                ->pluck('created_at', 'id')->all());
        }
        $telat = $cocok->filter(fn ($t) => $t === null || $t->gt($waktu))->keys();
        $isuId = $telat->chunk(500)->flatMap(fn ($ids) => Mention::query()->whereIn('sumber_konten_id', $ids->all())->distinct()->pluck('isu_id'))->unique();

        if (! $simpan) {
            return ['cocok' => $cocok->count(), 'postingan' => $telat->count(),
                'alert' => $isuId->chunk(500)->sum(fn ($ids) => Isu::query()->whereIn('id', $ids->all())->where('created_at', '>', $waktu)->count())];
        }

        foreach ($telat->chunk(500) as $ids) {
            SumberKonten::query()->whereIn('id', $ids->all())->toBase()->update(['created_at' => $waktu]);
        }
        // Alert ikut postingan paling awalnya; updated_at tidak disentuh.
        $alert = 0;
        foreach ($isuId->chunk(500) as $ids) {
            $awal = Mention::query()->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
                ->whereIn('mention.isu_id', $ids->all())->groupBy('mention.isu_id')
                ->selectRaw('mention.isu_id, min(sumber_konten.created_at) as awal')->pluck('awal', 'isu_id');
            foreach ($awal as $id => $t) {
                $alert += Isu::query()->whereKey($id)->where('created_at', '>', $t)->toBase()->update(['created_at' => $t]);
            }
        }

        return ['cocok' => $cocok->count(), 'postingan' => $telat->count(), 'alert' => $alert];
    }
}
