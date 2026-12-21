<?php

namespace App\Http\Controllers\Api;

use App\Enums\Hak;
use App\Http\Controllers\Controller;
use App\Models\KamusSlang;
use App\Services\Konfigurasi\KonfigurasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KonfigurasiController extends Controller
{
    public function __construct(private readonly KonfigurasiService $konfigurasi) {}

    public function kataKunci(Request $request): JsonResponse
    {
        $data = $request->validate([
            'perubahan' => ['required', 'array', 'min:1', 'max:200'],
            'perubahan.*.kelompok' => ['required', 'in:utama,lanjutan'],
            'perubahan.*.kata' => ['required', 'string', 'max:120'],
            'perubahan.*.aktif' => ['required', 'boolean'],
            'perubahan.*.topik' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            return response()->json(['jumlah' => $this->konfigurasi->ubahKataKunci($request->user(), $data['perubahan'])]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function kamusSlang(Request $request): JsonResponse
    {
        abort_unless($request->user()->punyaHak(Hak::AdminKonfigurasi), 403, 'Peran Anda tidak punya hak mengubah konfigurasi.');

        return response()->json(KamusSlang::orderBy('bentuk')->get(['bentuk', 'baku', 'aktif']));
    }

    public function ubahKamusSlang(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entri' => ['required', 'array', 'min:1', 'max:200'],
            'entri.*.bentuk' => ['required', 'string', 'max:80'],
            'entri.*.baku' => ['required', 'string', 'max:120'],
            'entri.*.aktif' => ['required', 'boolean'],
        ]);

        return response()->json(['jumlah' => $this->konfigurasi->ubahKamusSlang($request->user(), $data['entri'])]);
    }

    public function ambang(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ambang' => ['required', 'array'],
            'ambang.*' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);

        return response()->json(['versi' => $this->konfigurasi->ubahAmbang($request->user(), $data['ambang'])]);
    }
}
