<?php

namespace App\Http\Controllers\Api;

use App\Enums\PeranKode;
use App\Http\Controllers\Controller;
use App\Models\PenugasanPeran;
use App\Models\Pengguna;
use App\Services\Akun\AkunService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminPenggunaController extends Controller
{
    public function __construct(private readonly AkunService $akun) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:pengguna,email'],
            'nrp' => ['nullable', 'string', 'max:30', 'unique:pengguna,nrp'],
            'satuan_id' => ['required', 'integer', 'exists:satuan,id'],
            'peran' => ['required', 'array', 'min:1'],
            'peran.*.kode' => ['required', Rule::exists('peran', 'kode')],
            'peran.*.cakupan_satuan_id' => ['required', 'integer', 'exists:satuan,id'],
        ]);

        $hasil = $this->akun->buat($request->user(), $data);

        // Kata sandi awal hanya ditampilkan sekali; akun wajib menggantinya saat masuk pertama.
        return response()->json([
            'pengguna' => $hasil['pengguna']->only(['id', 'nama', 'email', 'satuan_id', 'harus_ganti_sandi']),
            'kata_sandi_awal' => $hasil['kata_sandi_awal'],
        ], 201);
    }

    public function aktif(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['aktif' => ['required', 'boolean']]);

        $pengguna = $this->akun->setAktif($request->user(), Pengguna::findOrFail($id), $data['aktif']);

        return response()->json(['id' => $pengguna->id, 'aktif' => $pengguna->aktif]);
    }

    public function tambahPeran(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'kode' => ['required', Rule::exists('peran', 'kode')],
            'cakupan_satuan_id' => ['required', 'integer', 'exists:satuan,id'],
        ]);

        $this->pastikanSuperAdmin($request);

        $penugasan = $this->akun->tambahPeran($request->user(), Pengguna::findOrFail($id), $data['kode'], $data['cakupan_satuan_id']);

        return response()->json($penugasan, 201);
    }

    public function hapusPeran(Request $request, int $id, int $penugasan): JsonResponse
    {
        $item = PenugasanPeran::where('pengguna_id', $id)->whereKey($penugasan)->firstOrFail();

        $this->akun->hapusPeran($request->user(), $item);

        return response()->json(['ok' => true]);
    }

    private function pastikanSuperAdmin(Request $request): void
    {
        abort_unless($request->user()->punyaPeran(PeranKode::SuperAdmin), 403, 'Hanya Super Admin.');
    }
}
