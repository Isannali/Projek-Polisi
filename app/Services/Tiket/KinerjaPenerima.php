<?php

namespace App\Services\Tiket;

use App\Enums\StatusTiket;
use App\Models\TiketDisposisi;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kinerja penerima link penanganan, dihitung per satuan per tiket sejak link pertama satuan itu dibuat,
 * supaya satuan tidak menanggung lama proses sebelum perintah sampai. Beberapa link satuan yang sama pada
 * satu tiket (misalnya Polres dan fungsinya) dihitung sekali.
 *
 * - Poin hanya dari tiket yang ditutup dalam periode: respons dari bukti pertama; penyelesaian saat link
 *   terakhir yang wajib selesai mengunggah, atau minus bila tidak pernah selesai dan batasnya terlewat.
 * - Tanpa respons: link dibuat dalam periode, melewati batas poin respons terakhir tanpa satu bukti pun.
 * - Link yang dicabut sebelum batas respons tanpa bukti (misalnya salah kirim) tidak dihitung. Link yang
 *   dicabut sesudahnya tetap dihitung, supaya minus tidak hilang dengan mencabut link.
 * - Satuan tingkat Polda dilewati karena sudah dinilai dari tiketnya.
 */
class KinerjaPenerima
{
    public function __construct(private readonly PoinRespons $poin) {}

    /**
     * @param  Builder  $tiket  tiket yang boleh dilihat pengguna
     * @param  Builder  $satuan  satuan dalam cakupan pengguna
     * @return Collection<int, object{satuan_tujuan_id: int, tiket: int, respons: int, penyelesaian: int, diam: int}>
     */
    public function hitung(Builder $tiket, Builder $satuan, CarbonInterface $awal, CarbonInterface $akhir): Collection
    {
        $batasRespons = PoinRespons::batasPenaltiDetik();
        $batasSelesai = (int) collect(app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian'))->max('maks_menit');

        $link = TiketDisposisi::query()
            ->whereHas('satuan', fn ($q) => $q->whereNotIn('jenis', ['mabes', 'polda', \App\Models\Satuan::INSTANSI]))
            ->where(fn ($q) => $q->whereIn('tiket_id', (clone $tiket)->select('tiket.id'))->orWhereIn('satuan_id', (clone $satuan)->select('satuan.id')))
            ->where(fn ($q) => $q->whereBetween('created_at', [$awal, $akhir])
                ->orWhereHas('tiket', fn ($t) => $t->whereBetween('ditutup_pada', [$awal, $akhir])))
            ->with(['bukti', 'anak', 'tiket'])
            ->get()
            ->reject(fn (TiketDisposisi $d) => $d->dicabut_pada !== null && $d->bukti->isEmpty()
                && $d->created_at->diffInSeconds($d->dicabut_pada) < $batasRespons);

        $baris = [];

        foreach ($link->groupBy(fn (TiketDisposisi $d) => $d->tiket_id.'-'.$d->satuan_id) as $grup) {
            $tiketnya = $grup->first()->tiket;
            $mulai = $grup->min('created_at');
            $bukti = $grup->flatMap->bukti;
            $id = $grup->first()->satuan_id;
            $b = $baris[$id] ?? ['satuan_tujuan_id' => $id, 'tiket' => 0, 'respons' => 0, 'penyelesaian' => 0, 'diam' => 0];

            if ($bukti->isEmpty()) {
                // Diam diukur sampai tiket ditutup, atau sampai semua linknya dicabut.
                $dicabut = $grup->contains(fn (TiketDisposisi $d) => $d->dicabut_pada === null) ? null : $grup->max('dicabut_pada');
                $sampai = $dicabut ?? $tiketnya->ditutup_pada ?? now();

                if ($mulai->between($awal, $akhir) && $mulai->diffInSeconds($sampai) >= $batasRespons) {
                    $b['diam']++;
                    $baris[$id] = $b;
                }

                continue;
            }

            if ($tiketnya->status !== StatusTiket::Tertangani || ! $tiketnya->ditutup_pada?->between($awal, $akhir)) {
                continue;
            }

            $b['tiket']++;
            $b['respons'] += $this->poin->poinDariMenit($mulai, $bukti->min('waktu'));

            $wajib = $grup->filter(fn (TiketDisposisi $d) => $d->dicabut_pada === null && $d->anak->whereNull('dicabut_pada')->isEmpty());

            if ($wajib->isNotEmpty()) {
                $selesai = $wajib->map(fn (TiketDisposisi $d) => $d->bukti->where('tahap', 'penyelesaian')->min('waktu'));

                if (! $selesai->contains(null)) {
                    $b['penyelesaian'] += $this->poin->poinDariMenit($mulai, $selesai->max(), penyelesaian: true);
                } elseif ($mulai->diffInMinutes($tiketnya->ditutup_pada) > $batasSelesai) {
                    $b['penyelesaian'] += (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian_lewat');
                }
            }

            $baris[$id] = $b;
        }

        return collect(array_values($baris))->map(fn (array $b) => (object) $b);
    }
}
