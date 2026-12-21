<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Wa\WaMasuk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class WaWebhookController extends Controller
{
    public function masuk(Request $request, WaMasuk $wa): JsonResponse
    {
        $rahasia = (string) config('wa.rahasia');
        abort_if($rahasia === '', 503, 'Penerima WhatsApp belum diaktifkan.');
        abort_unless(hash_equals($rahasia, (string) $request->header('X-Wa-Rahasia')), 401);

        $data = $request->validate([
            'dari' => ['required', 'string', 'max:32'],
            'isi' => ['required', 'string', 'max:4000'],
            'id' => ['nullable', 'string', 'max:100'],
            'waktu' => ['nullable', 'date'],
        ], [], ['dari' => 'nomor pengirim', 'isi' => 'isi pesan', 'id' => 'id pesan']);

        $pesan = $wa->terima($data['dari'], $data['isi'], $data['id'] ?? null, isset($data['waktu']) ? Carbon::parse($data['waktu']) : null);

        // Selalu 200 agar penyedia tidak mengulang kiriman dari nomor yang memang tidak terdaftar.
        return response()->json(['status' => $pesan ? ($pesan->tiket_id ? 'dilekatkan' : 'masuk') : 'diabaikan']);
    }
}
