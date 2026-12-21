<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ingesti\KesehatanPengambilan;
use Illuminate\Http\JsonResponse;

/**
 * Pemeriksaan kesehatan untuk pemantau dari luar (UptimeRobot dan sejenisnya), tanpa masuk.
 * 200 dengan "status":"sehat" (atau "dijeda") bila normal, 503 dengan "status":"bermasalah" bila tidak.
 */
class SehatController extends Controller
{
    public function pengambilan(KesehatanPengambilan $kesehatan): JsonResponse
    {
        try {
            $hasil = $kesehatan->periksa();
        } catch (\Throwable $galat) {
            report($galat);
            $hasil = ['sehat' => false, 'status' => 'bermasalah', 'alasan' => 'pemeriksaan_gagal'];
        }

        return response()->json($hasil, $hasil['sehat'] ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
