<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Satuan;
use App\Services\Aduan\AduanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Penerimaan aduan dari kanal resmi: tanpa login, dibatasi laju, aman diulang dengan Idempotency-Key. */
class AduanController extends Controller
{
    public function simpan(Request $request, AduanService $layanan): JsonResponse
    {
        $data = $request->validate([
            'kanal' => ['nullable', 'string', Rule::in(AduanService::KANAL)],
            'nama_pelapor' => ['nullable', 'string', 'max:120'],
            'kontak' => ['nullable', 'string', 'max:120'],
            'isi' => ['required', 'string', 'min:10', 'max:5000'],
            'lokasi_teks' => ['nullable', 'string', 'max:255'],
            'satuan_kode' => ['nullable', 'string', 'max:60', Rule::exists('satuan', 'kode')],
        ], [], ['isi' => 'isi aduan', 'satuan_kode' => 'kode satuan']);

        $kunci = $request->header('Idempotency-Key');
        abort_if($kunci !== null && (strlen($kunci) > 100 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $kunci)), 422, 'Idempotency-Key tidak valid.');

        [$aduan, $baru] = $layanan->terima([
            'kanal' => $data['kanal'] ?? 'web',
            'nama_pelapor' => $data['nama_pelapor'] ?? null,
            'kontak' => $data['kontak'] ?? null,
            'isi' => $data['isi'],
            'lokasi_teks' => $data['lokasi_teks'] ?? null,
            'satuan_wilayah_id' => isset($data['satuan_kode']) ? Satuan::where('kode', $data['satuan_kode'])->value('id') : null,
        ], $kunci);

        return response()->json([
            'kode' => $aduan->kode,
            'status' => $aduan->status,
            'kurang' => $aduan->kurang(),
        ], $baru ? 201 : 200);
    }
}
