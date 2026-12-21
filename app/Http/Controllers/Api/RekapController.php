<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RekapBulanan;
use App\Services\Rekap\RekapBulanan as Layanan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class RekapController extends Controller
{
    public function __construct(private readonly Layanan $rekap) {}

    public function buat(Request $request, string $periode): JsonResponse
    {
        $rekap = $this->rekap->buat($periode, $request->user());

        return response()->json($rekap, 201);
    }

    public function unduh(Request $request, string $periode): Response
    {
        abort_unless(Layanan::bolehLihat($request->user()), 403, 'Rekap nasional tidak tersedia untuk peran Anda.');

        $rekap = RekapBulanan::where('periode', $periode)->whereNull('satuan_id')->firstOrFail();
        $isi = Storage::disk(config('filesystems.default'))->get($rekap->berkas_path);

        abort_unless(is_string($isi) && hash('sha256', $isi) === $rekap->sha256, 409, 'Berkas rekap hilang atau tidak cocok dengan kode keaslian (SHA-256). Susun ulang rekap periode ini.');

        return response($isi, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="rekap-'.$periode.'.pdf"',
            'X-Content-SHA256' => $rekap->sha256,
        ]);
    }
}
