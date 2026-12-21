<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusTiket;
use App\Http\Controllers\Controller;
use App\Models\Isu;
use App\Models\Satuan;
use App\Models\Tiket;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/** Satuan dalam cakupan untuk penanda peta di APK (sama dengan halaman Peta web). */
class PetaController extends Controller
{
    public function __construct(private readonly CakupanTiket $cakupan) {}

    public function index(Request $request): JsonResponse
    {
        $pengguna = $request->user();
        $global = $pengguna->perananAktif()->contains(fn ($item) => CakupanTiket::nasional($item));

        $satuan = Satuan::query()
            ->when(! $global, function ($query) use ($pengguna) {
                $query->where(function ($q) use ($pengguna) {
                    $q->whereRaw('1 = 0');
                    foreach ($pengguna->perananAktif() as $item) {
                        $q->orWhere('path', 'like', $item->cakupan->path.'%');
                    }
                });
            })
            ->whereNotNull('lintang')
            ->orderBy('path')
            ->get(['id', 'kode', 'nama', 'jenis', 'lintang', 'bujur']);
        // Tepat satu Polda dalam cakupan: bingkai [selatan, barat, utara, timur] ikut di baris Polda itu,
        // supaya peta APK dibuka di wilayahnya. Bentuk larik tetap; APK lama mengabaikan kunci ini.
        $bingkai = Satuan::bingkaiPeta($satuan->where('jenis', 'polda')->pluck('kode'));

        $ids = $satuan->pluck('id');
        $isu = Isu::query()->whereIn('level', ['tinggi', 'kritis'])->whereIn('satuan_wilayah_id', $ids)
            ->selectRaw('satuan_wilayah_id, count(*) as jumlah')->groupBy('satuan_wilayah_id')->pluck('jumlah', 'satuan_wilayah_id');
        $buka = Tiket::query()->whereNotIn('status', StatusTiket::nilaiSelesai())->whereIn('satuan_tujuan_id', $ids)
            ->selectRaw('satuan_tujuan_id, count(*) as jumlah')->groupBy('satuan_tujuan_id')->pluck('jumlah', 'satuan_tujuan_id');
        $lewat = Tiket::query()->whereNotIn('status', StatusTiket::nilaiSelesai())->where('sla_batas_at', '<', now())
            ->whereIn('satuan_tujuan_id', $ids)
            ->selectRaw('satuan_tujuan_id, count(*) as jumlah')->groupBy('satuan_tujuan_id')->pluck('jumlah', 'satuan_tujuan_id');

        return response()->json($satuan->map(fn (Satuan $s) => [
            'id' => $s->id,
            'nama' => $s->nama,
            'jenis' => $s->jenis,
            'lintang' => (float) $s->lintang,
            'bujur' => (float) $s->bujur,
            'isu' => (int) ($isu[$s->id] ?? 0),
            'tiket_buka' => (int) ($buka[$s->id] ?? 0),
            'tiket_lewat' => (int) ($lewat[$s->id] ?? 0),
            'bingkai' => $bingkai && $s->jenis === 'polda' ? array_merge(...$bingkai) : null,
        ])->values());
    }
}
