<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ingesti\PemicuWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pemicu pengambilan dari layanan cron luar. GitHub schedule sering terlewat, jadi workflow apify-ingest
 * dijalankan lewat workflow_dispatch oleh permintaan ini. Slot per jam tetap dijaga IngestKontenCommand.
 */
class CronController extends Controller
{
    public function ingest(Request $request, PemicuWorkflow $pemicu): JsonResponse
    {
        $rahasia = (string) config('services.cron.secret');
        if ($rahasia === '' || ! hash_equals($rahasia, (string) $request->bearerToken())) {
            return response()->json(['pesan' => 'Tidak diizinkan.'], 401);
        }

        return response()->json(['dipicu' => $pemicu->picu()]);
    }
}
