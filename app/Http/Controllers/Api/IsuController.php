<?php

namespace App\Http\Controllers\Api;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\StatusVerifikasi;
use App\Http\Controllers\Controller;
use App\Models\Isu;
use App\Services\Isu\IsuService;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IsuController extends Controller
{
    public function __construct(
        private readonly CakupanTiket $cakupan,
        private readonly IsuService $isu,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->cakupan->isu($request->user())->with('kataKunci:id,kata,topik,kelompok');

        if ($level = $request->query('level')) {
            $request->validate(['level' => [Rule::enum(LevelIsu::class)]]);
            $query->where('level', $level);
        }

        if ($status = $request->query('status_verifikasi')) {
            $request->validate(['status_verifikasi' => [Rule::enum(StatusVerifikasi::class)]]);
            $query->where('status_verifikasi', $status);
        }

        return response()->json($query->orderByDesc('skor')->orderByDesc('id')->paginate(20));
    }

    public function antrean(Request $request): JsonResponse
    {
        abort_unless($request->user()->punyaHak(Hak::IsuVerifikasi), 403, 'Peran Anda tidak punya hak memverifikasi data.');

        return response()->json($this->isu->antrean($this->cakupan->isu($request->user()))->orderByDesc('skor')->orderByDesc('id')->with('kataKunci:id,kata,topik')->paginate(20));
    }

    public function earlyWarning(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'catatan' => ['nullable', 'string', 'max:2000'],
            'rekomendasi' => ['nullable', 'string', 'max:2000'],
        ]);

        $isu = $this->isu->kirimEarlyWarning(
            $this->temukan($request, $id),
            $request->user(),
            $data['catatan'] ?? null,
            $data['rekomendasi'] ?? null,
        );

        return response()->json($isu);
    }

    public function tidakRelevan(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:2000']]);

        $isu = $this->isu->tandaiTidakRelevan($this->temukan($request, $id), $request->user(), $data['alasan']);

        return response()->json($isu);
    }

    private function temukan(Request $request, int $id): Isu
    {
        return $this->cakupan->isu($request->user())->whereKey($id)->firstOrFail();
    }
}
